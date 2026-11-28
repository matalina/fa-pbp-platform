<?php

namespace App\Console\Commands;

use App\Import\Wiki\WikiImporter;
use App\Import\Wiki\WikiSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan fa:import-wiki [--dry-run] [--no-fetch] [--retry-failed] [--json]
 *
 * Imports the Yada Wiki from WordPress: categories, pages (as blocks),
 * images, character pages merged into profiles, past lives and the
 * Mythos posts. Run after fa:import-accounts, fa:import-forums and
 * fa:import-profiles. Then run fa:import-forums and fa:import-messages
 * again so their links to WordPress media point at the copies. Safe to
 * run again: see WikiImporter.
 */
class ImportWiki extends Command
{
    protected $signature = 'fa:import-wiki
        {--dry-run : Work everything out and report, but save nothing}
        {--no-fetch : Don\'t download images; use only the ones already here}
        {--retry-failed : Try again images that failed to download before}
        {--json : Print the report as JSON}';

    protected $description = 'Import the WordPress wiki (Yada Wiki) into the wiki and bio pages, with a report';

    public function handle(WikiImporter $importer): int
    {
        $source = WikiSource::fromConfig();

        if ($source === null) {
            $this->components->error('No WordPress database is set (WORDPRESS_DB_DATABASE).');

            return self::FAILURE;
        }

        $report = $importer->run($source, [
            'dry_run' => (bool) $this->option('dry-run'),
            'fetch' => ! $this->option('no-fetch'),
            'retry_failed' => (bool) $this->option('retry-failed'),
        ], fn (int $done, int $total) => $this->output->isVerbose() ? $this->line("  {$done}/{$total} pages") : null);

        $data = $report->toArray();
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = 'import/wiki-'.now()->format('Ymd-His').'.json';

        if (! $this->option('dry-run')) {
            Storage::disk('local')->put($path, $json);
        }

        if ($this->option('json')) {
            $this->line($json);

            return self::SUCCESS;
        }

        $this->components->info(($this->option('dry-run') ? 'Dry run: nothing saved. ' : '').'WordPress wiki import');

        foreach ($report->counts as $key => $n) {
            $this->components->twoColumnDetail(ucfirst(str_replace('_', ' ', $key)), number_format($n));
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Mythos posts</>', (string) count($report->mythos));

        foreach ($report->mythos as $row) {
            $this->components->twoColumnDetail($row['post'], $row['page'] ? "→ {$row['page']} (+{$row['added']})" : 'no page found');
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Needs a look</>', (string) count($report->notes));
        $this->components->bulletList($report->notes);

        if (! $this->option('dry-run')) {
            $this->components->info("Full report: storage/app/private/{$path}");
        }

        return self::SUCCESS;
    }
}
