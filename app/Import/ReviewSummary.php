<?php

namespace App\Import;

use App\Models\ImportMatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * What's left for staff to check on the switch-day review, for its tabs,
 * and the links and files the imports couldn't place (from their latest
 * reports and the download log).
 */
class ReviewSummary
{
    /** Report file prefix => what it covers. */
    public const REPORTS = [
        'forums' => 'Forum posts and signatures',
        'messages' => 'Private messages',
        'wiki' => 'Wiki and bio pages',
        'site' => 'Site pages',
    ];

    /**
     * @return array{logins: int, profiles: int, characters: int, links: int, files: int}
     */
    public function counts(): array
    {
        $open = fn (string $kind, array $statuses) => ImportMatch::query()->where('kind', $kind)->whereIn('status', $statuses)->count();

        return [
            'logins' => Schema::hasTable('mybb_import_folds') ? DB::table('mybb_import_folds')->where('status', 'suggested')->count() : 0,
            'profiles' => $open(ImportMatch::STATISTICS, [ImportMatch::SUGGESTED, ImportMatch::UNMATCHED])
                + $open(ImportMatch::BIO_THREAD, [ImportMatch::SUGGESTED]),
            'characters' => $open(ImportMatch::WIKI_PAGE, [ImportMatch::SUGGESTED]) + $open(ImportMatch::PAST_LIFE, [ImportMatch::SUGGESTED]),
            'links' => array_sum(array_map(fn (array $r) => count($r['patterns']), $this->unmappedLinks())),
            'files' => DB::table('import_fetches')->where('status', 'failed')->count(),
        ];
    }

    /**
     * Each import's links to old addresses it couldn't map, most common first.
     *
     * @return list<array{key: string, label: string, ranAt: string|null, patterns: list<array{pattern: string, count: int, examples: list<int>}>}>
     */
    public function unmappedLinks(): array
    {
        $out = [];

        foreach (self::REPORTS as $key => $label) {
            $file = $this->latest($key);
            $report = $file ? json_decode((string) Storage::disk('local')->get($file), true) : null;
            $patterns = [];

            foreach ((array) ($report['unmapped_links'] ?? []) as $pattern => $row) {
                $patterns[] = [
                    'pattern' => (string) $pattern,
                    'count' => (int) ($row['count'] ?? 0),
                    'examples' => array_values(array_map('intval', (array) ($row['examples'] ?? []))),
                ];
            }

            usort($patterns, fn (array $a, array $b) => $b['count'] <=> $a['count']);

            $out[] = [
                'key' => $key,
                'label' => $label,
                'ranAt' => $file ? date(DATE_ATOM, Storage::disk('local')->lastModified($file)) : null,
                'patterns' => $patterns,
            ];
        }

        return $out;
    }

    /**
     * The newest report of one import, e.g. import/forums-20261128-213200.json.
     */
    private function latest(string $prefix): ?string
    {
        $files = array_filter(
            Storage::disk('local')->files('import'),
            fn (string $f) => (bool) preg_match('#^import/'.preg_quote($prefix, '#').'-\d{8}-\d{6}\.json$#', $f),
        );
        rsort($files);

        return $files[0] ?? null;
    }
}
