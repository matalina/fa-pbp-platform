<?php

namespace App\Console\Commands;

use App\Support\UpgradeSummary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * php artisan fa:upgrade [--skip-downloads] [--retry-failed] [--from=step] [--only=step]
 *
 * Takes a fresh install (or one that has run this before) to a fully
 * imported site in one go: migrations, then every import in the order
 * each one needs, then a check of who is admin and a table of counts.
 * Reads MyBB (mybb_ tables) and WordPress (wp_ tables) from the
 * connections in .env; on the live server both point at fa_home.
 *
 * Safe to run again: every import updates in place, keeps what staff
 * decided on the review screen and never overwrites anything edited on
 * the site. Files already downloaded are reused.
 */
class Upgrade extends Command
{
    protected $signature = 'fa:upgrade
        {--skip-downloads : Don’t fetch attachments, avatars or images this time}
        {--retry-failed : Try again the files that couldn’t be fetched before}
        {--from= : Start at this step (after a failure), e.g. --from=wiki}
        {--only= : Run just this step}
        {--force : Don’t ask before running in production}';

    protected $description = 'Run every migration and import in order, from the old MyBB and WordPress data, and report counts';

    /**
     * The steps in order. The forum import runs twice: the second pass,
     * after the wiki import has brought the WordPress media home, points
     * old posts' media links at the copies (and so do messages).
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    private function steps(): array
    {
        $skip = (bool) $this->option('skip-downloads');
        $retry = (bool) $this->option('retry-failed');
        $fetch = array_filter(['--skip-downloads' => $skip, '--retry-failed' => $retry]);
        $wpFetch = array_filter(['--no-fetch' => $skip, '--retry-failed' => $retry]);

        return [
            'migrate' => ['Database tables', 'migrate', ['--force' => true]],
            'accounts' => ['Accounts and characters', 'fa:import-accounts', []],
            'forums' => ['Forums, threads and posts', 'fa:import-forums', $fetch],
            'profiles' => ['Character profiles', 'fa:import-profiles', []],
            'wiki' => ['Wiki, bios and past lives', 'fa:import-wiki', $wpFetch],
            'site' => ['Site pages and news', 'fa:import-site', $wpFetch],
            'forum-links' => ['Forum links to the new media', 'fa:import-forums', ['--skip-downloads' => true]],
            'messages' => ['Private messages', 'fa:import-messages', []],
        ];
    }

    public function handle(UpgradeSummary $summary): int
    {
        $steps = $this->steps();
        $only = $this->option('only');
        $from = $this->option('from');

        foreach (array_filter([$only, $from]) as $name) {
            if (! isset($steps[$name])) {
                $this->components->error("No step called “{$name}”. Steps: ".implode(', ', array_keys($steps)).'.');

                return self::FAILURE;
            }
        }

        if (app()->isProduction() && ! $this->option('force') && ! $this->confirm('Run the upgrade on this production site?')) {
            return self::FAILURE;
        }

        if (! $this->preflight()) {
            return self::FAILURE;
        }

        if ($only !== null) {
            $steps = [$only => $steps[$only]];
        } elseif ($from !== null) {
            $steps = array_slice($steps, (int) array_search($from, array_keys($steps), true), null, true);
        }

        $started = microtime(true);
        $timings = [];

        foreach ($steps as $name => [$label, $command, $arguments]) {
            $this->newLine();
            $this->components->info("Step {$name}: {$label}");
            $t = microtime(true);

            // Each step runs in a process of its own, as it would by hand:
            // nothing one import remembers in memory leaks into the next.
            $argv = [PHP_BINARY, base_path('artisan'), $command, '--no-interaction'];

            foreach ($arguments as $option => $value) {
                $argv[] = $value === true ? $option : "{$option}={$value}";
            }

            try {
                $code = Process::forever()->path(base_path())
                    ->run($argv, fn (string $type, string $output) => $this->output->write($output))
                    ->exitCode() ?? self::FAILURE;
            } catch (Throwable $e) {
                $this->components->error("{$label} failed: ".$e->getMessage());
                $code = self::FAILURE;
            }

            $timings[$name] = round(microtime(true) - $t, 1);

            if ($code !== self::SUCCESS) {
                $this->components->error("Stopped at step {$name}. Fix it, then run: php artisan fa:upgrade --from={$name}");

                return self::FAILURE;
            }
        }

        if (! file_exists(public_path('storage'))) {
            $this->call('storage:link');
        }

        $total = round(microtime(true) - $started, 1);
        $counts = $summary->counts();
        $roles = $summary->roles();

        $this->newLine();
        $this->components->info('Done in '.self::duration($total));

        foreach ($timings as $name => $seconds) {
            $this->components->twoColumnDetail("<fg=gray>{$name}</>", self::duration($seconds));
        }

        $this->newLine();
        $this->components->info('What the site now holds');

        foreach ($counts as $label => $n) {
            $this->components->twoColumnDetail($label, number_format($n));
        }

        $this->newLine();
        $this->components->info('Admins and editors');

        foreach ($roles['lines'] as $line) {
            $this->components->twoColumnDetail($line[0], $line[1]);
        }

        foreach ($roles['problems'] as $problem) {
            $this->components->warn($problem);
        }

        $this->newLine();
        $this->line('  Next: staff review the matches at /staff/import-review before the site opens.');

        Storage::disk('local')->put('import/upgrade-'.now()->format('Ymd-His').'.json', (string) json_encode([
            'seconds' => $total,
            'steps' => $timings,
            'counts' => $counts,
            'roles' => $roles,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $roles['problems'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Everything the imports need, checked before anything changes.
     */
    private function preflight(): bool
    {
        $problems = [];

        if (config('app.key') === null || config('app.key') === '') {
            $problems[] = 'APP_KEY is empty: run php artisan key:generate.';
        }

        $checks = [
            'the site database' => [config('database.default'), null],
            'MyBB' => [config('fa-import.mybb.connection'), config('fa-import.mybb.prefix').'users'],
            'WordPress' => [config('fa-import.wordpress.connection'), config('fa-import.wordpress.prefix').'posts'],
        ];

        foreach ($checks as $what => [$connection, $table]) {
            if ($connection === null) {
                $problems[] = "No database is set for {$what} (see WORDPRESS_DB_DATABASE in .env).";

                continue;
            }

            try {
                $db = DB::connection($connection);
                $db->getPdo();

                if ($table !== null && ! $db->getSchemaBuilder()->hasTable($table)) {
                    $problems[] = "{$what}: there's no {$table} table in ".$db->getDatabaseName().'.';
                }
            } catch (Throwable $e) {
                $problems[] = "Can't reach the {$what} database: ".$e->getMessage();
            }
        }

        foreach ($problems as $problem) {
            $this->components->error($problem);
        }

        return $problems === [];
    }

    public static function duration(float $seconds): string
    {
        return $seconds < 60 ? "{$seconds} s" : sprintf('%d min %02d s', intdiv((int) $seconds, 60), (int) $seconds % 60);
    }
}
