<?php

namespace App\Console\Commands;

use App\Characters\SummaryNames;
use App\Models\Thread;
use App\Models\ThreadSummary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Loads thread summaries written by chronicle/ (the nightly summarizer, one
 * thread-<tid>.json per thread) and links the characters each names.
 * Safe to run again: a thread's summary and links are replaced each time.
 */
class ImportSummaries extends Command
{
    protected $signature = 'fa:import-summaries
        {path? : Folder holding the thread-<tid>.json files (default: chronicle/output/summaries)}
        {--unmatched=25 : How many unmatched names to list at the end}';

    protected $description = 'Import AI thread summaries from fa-chronicle and link the characters they name';

    public function handle(): int
    {
        $dir = rtrim((string) ($this->argument('path') ?? base_path('chronicle/output/summaries')), '/');
        $files = glob("{$dir}/thread-*.json") ?: [];

        if ($files === []) {
            $this->error("No thread-*.json files in {$dir}.");

            return self::FAILURE;
        }

        $names = new SummaryNames;
        $known = Thread::query()->pluck('id')->flip();
        $imported = $missing = $bad = $links = 0;
        /** @var array<string, int> $unmatched */
        $unmatched = [];

        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);

            if (! is_array($data) || ! isset($data['tid'], $data['events'], $data['beats'])) {
                $bad++;
                $this->warn('Skipped (not a summary): '.basename($file));

                continue;
            }

            $tid = (int) $data['tid'];

            if (! $known->has($tid)) {
                $missing++;

                continue;
            }

            [$summary, $people] = $this->parse($data);
            $rows = [];
            $cast = [];

            foreach ($people as $person) {
                $id = $names->match($person['name'], $person['other']);

                // Everyone on scene, once each, in order of appearance.
                if ($person['role'] === ThreadSummary::PRESENT) {
                    $key = $id ?? mb_strtolower($person['name']);
                    $cast[$key] ??= ['name' => $person['name'], 'character_id' => $id];
                }

                if ($id === null) {
                    $unmatched[$person['name']] = ($unmatched[$person['name']] ?? 0) + 1;

                    continue;
                }

                // Someone both present and mentioned counts as present.
                if (! isset($rows[$id]) || $person['role'] === ThreadSummary::PRESENT) {
                    $rows[$id] = ['thread_id' => $tid, 'character_id' => $id, 'role' => $person['role'], 'name' => mb_substr($person['name'], 0, 120)];
                }
            }

            $summary['people'] = array_values($cast);

            DB::transaction(function () use ($tid, $summary, $rows) {
                ThreadSummary::query()->updateOrCreate(['thread_id' => $tid], $summary);
                DB::table('thread_summary_characters')->where('thread_id', $tid)->delete();
                DB::table('thread_summary_characters')->insert(array_values($rows));
            });

            $imported++;
            $links += count($rows);
        }

        $this->info("Imported {$imported} summaries, linking {$links} characters.");

        if ($missing) {
            $this->line("{$missing} summaries are for threads this site doesn't have, and were skipped.");
        }

        if ($bad) {
            $this->warn("{$bad} files weren't summaries.");
        }

        if ($unmatched !== [] && (int) $this->option('unmatched') > 0) {
            arsort($unmatched);
            $this->line('Names that matched no character (NPCs, PPCs, or names that fit several characters):');
            $this->table(['Name', 'Threads'], collect($unmatched)->take((int) $this->option('unmatched'))
                ->map(fn (int $n, string $name) => [$name, $n])->values()->all());
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<array{name: string, role: string, other: list<string>}>}
     */
    private function parse(array $data): array
    {
        $pids = [];

        foreach ($data['posts'] ?? [] as $post) {
            $pids[(int) $post['n']] = isset($post['pid']) ? (int) $post['pid'] : null;
        }

        $events = array_map(fn (array $e) => [
            'text' => (string) $e['event'],
            'pid' => $pids[(int) ($e['posts'][0] ?? 0)] ?? null,
        ], $data['events']);

        $present = $mentioned = [];
        $beats = [];

        foreach ($data['beats'] as $b) {
            $here = array_values(array_unique([...($b['written_as'] ?? []), ...($b['present'] ?? [])]));
            $beats[] = [
                'n' => (int) $b['n'],
                'pid' => $pids[(int) $b['n']] ?? null,
                'text' => (string) $b['beat'],
                'present' => $here,
                'mentioned' => array_values($b['mentioned'] ?? []),
            ];
            $present = [...$present, ...$here];
            $mentioned = [...$mentioned, ...($b['mentioned'] ?? [])];
        }

        foreach ($data['mentioned_characters'] ?? [] as $m) {
            $mentioned[] = (string) $m['name'];
        }

        $other = $this->otherNames($data);
        $people = [];

        foreach (['present' => $present, 'mentioned' => $mentioned] as $role => $list) {
            foreach (array_unique(array_filter(array_map('strval', $list))) as $name) {
                $people[] = ['name' => $name, 'role' => $role, 'other' => $other(mb_strtolower($name))];
            }
        }

        $summary = [
            'events' => $events,
            'beats' => $beats,
            'model' => (string) ($data['model'] ?? ''),
            'prompt_version' => (int) ($data['prompt_version'] ?? 0),
            'generated_at' => isset($data['generated_at']) ? now()->parse($data['generated_at']) : null,
        ];

        return [$summary, $people];
    }

    /**
     * The other names a summary gives someone: its alias list, and the full
     * names in its cast list that start with a first name it uses alone.
     *
     * @param  array<string, mixed>  $data
     * @return callable(string): list<string>
     */
    private function otherNames(array $data): callable
    {
        $aliases = [];

        foreach ($data['aliases'] ?? [] as $a) {
            $all = [(string) $a['name'], ...array_map('strval', $a['also_called'] ?? [])];

            foreach ($all as $n) {
                $aliases[mb_strtolower($n)] = array_merge($aliases[mb_strtolower($n)] ?? [], $all);
            }
        }

        $cast = [];

        foreach ($data['cast'] ?? [] as $c) {
            foreach ([...($c['main'] ?? []), ...($c['ppcs'] ?? [])] as $full) {
                $first = mb_strtolower((string) strtok((string) $full, ' '));
                $cast[$first][] = (string) $full;
            }
        }

        return function (string $name) use ($aliases, $cast): array {
            $out = $aliases[$name] ?? [];

            // Only when the first name is unambiguous within this thread's cast.
            if (! str_contains($name, ' ') && count($cast[$name] ?? []) === 1) {
                $out[] = $cast[$name][0];
            }

            return array_values(array_unique($out));
        };
    }
}
