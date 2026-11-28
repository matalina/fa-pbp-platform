<?php

namespace App\Jobs;

use App\Import\Wiki\WikiImporter;
use App\Import\Wiki\WikiSource;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * The wiki import, run again from the matching screen so staff choices
 * take effect. It downloads nothing new (images come from earlier runs).
 */
class RunWikiImport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function handle(WikiImporter $importer): void
    {
        $source = WikiSource::fromConfig();

        if ($source === null) {
            return;
        }

        $report = $importer->run($source, ['fetch' => false]);
        Storage::disk('local')->put('import/wiki-'.now()->format('Ymd-His').'.json', (string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
