<?php

namespace App\Console\Commands;

use App\Import\Site\SiteImporter;
use App\Import\Wiki\WikiSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan fa:import-site [--dry-run] [--no-fetch] [--retry-failed] [--json]
 *
 * Moves the old WordPress main site's pages into site pages and wiki
 * pages (see SiteImporter). Run after fa:import-wiki; safe to run again.
 */
class ImportSite extends Command
{
    protected $signature = 'fa:import-site
        {--dry-run : Work everything out and report, but save nothing}
        {--no-fetch : Don\'t download images; use only the ones already here}
        {--retry-failed : Try again images that failed to download before}
        {--json : Print the report as JSON}';

    protected $description = 'Import the WordPress main site\'s pages into site pages and the wiki, with a report';

    public function handle(SiteImporter $importer): int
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
        ]);

        $json = (string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = 'import/site-'.now()->format('Ymd-His').'.json';

        if (! $this->option('dry-run')) {
            Storage::disk('local')->put($path, $json);
        }

        if ($this->option('json')) {
            $this->line($json);

            return self::SUCCESS;
        }

        $this->components->info(($this->option('dry-run') ? 'Dry run: nothing saved. ' : '').'WordPress main site import');

        foreach ($report->counts as $key => $n) {
            $this->components->twoColumnDetail(ucfirst(str_replace('_', ' ', $key)), number_format($n));
        }

        if ($report->notes !== []) {
            $this->newLine();
            $this->components->bulletList($report->notes);
        }

        if (! $this->option('dry-run')) {
            $this->components->info("Full report: storage/app/private/{$path}");
        }

        return self::SUCCESS;
    }
}
