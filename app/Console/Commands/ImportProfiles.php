<?php

namespace App\Console\Commands;

use App\Import\Profiles\ProfileImporter;
use App\Import\Profiles\ProfileSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan fa:import-profiles [--dry-run] [--json]
 *
 * Fills character profiles from MyBB's profile fields and the Character
 * Statistics page, and links each character's bio thread. Run after
 * fa:import-accounts and fa:import-forums. Staff review the matching list
 * at /staff/import-review; re-runs keep their choices.
 */
class ImportProfiles extends Command
{
    protected $signature = 'fa:import-profiles
        {--dry-run : Work everything out and report, but save nothing}
        {--json : Print the report as JSON}';

    protected $description = 'Import character profile data (MyBB fields, the Statistics page, bio threads), with a report';

    public function handle(ProfileImporter $importer): int
    {
        $report = $importer->run(ProfileSource::fromConfig(), ['dry_run' => (bool) $this->option('dry-run')]);
        $data = $report->toArray();
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = 'import/profiles-'.now()->format('Ymd-His').'.json';

        if (! $this->option('dry-run')) {
            Storage::disk('local')->put($path, $json);
        }

        if ($this->option('json')) {
            $this->line($json);

            return self::SUCCESS;
        }

        $this->components->info(($this->option('dry-run') ? 'Dry run: nothing saved. ' : '').'Character profile import');

        $sections = [
            'Character Statistics page' => [
                'statistics_rows' => 'Rows on the page',
                'statistics_auto' => 'Matched by exact name',
                'statistics_suggested' => 'Matched loosely (accents, nicknames): staff to confirm',
                'statistics_confirmed' => 'Confirmed by staff',
                'statistics_ignored' => 'Set aside by staff',
                'statistics_unmatched' => 'Not matched (listed below)',
            ],
            'MyBB profile fields' => ['mybb_rows_with_values' => 'Characters with values'],
            'Profiles' => [
                'profiles_filled' => 'Filled in',
                'profiles_from_statistics' => '…using a Statistics row',
                'profiles_from_mybb_only' => '…from MyBB fields only',
                'profiles_skipped_edited_on_site' => 'Left alone: edited on the new site',
                'characters_renamed' => 'Given the full name from their row (old name kept for tags)',
                'characters_name_kept' => 'Kept their own name (a title); full name kept for tags',
            ],
            'Biographies & Backstory' => [
                'bio_threads' => 'Threads',
                'bio_threads_auto' => 'Linked to the character who posted them',
                'bio_threads_confirmed' => 'Linked by staff',
                'bio_threads_ignored' => 'Set aside by staff',
                'bio_threads_unmatched' => 'Posted by no character',
                'bio_threads_extra' => 'Extra threads (the character has an older one)',
                'characters_with_bio_thread' => 'Characters with a bio thread',
                'characters_without_bio_thread' => 'Characters without one',
            ],
        ];

        foreach ($sections as $title => $lines) {
            $this->components->twoColumnDetail("<fg=gray>{$title}</>");

            foreach ($lines as $key => $label) {
                if (isset($report->counts[$key])) {
                    $this->components->twoColumnDetail($label, number_format($report->get($key)));
                }
            }

            $this->newLine();
        }

        $this->components->twoColumnDetail('<fg=gray>Statistics rows not matched</>', (string) count($report->unmatchedRows));
        $this->components->bulletList($report->unmatchedRows);
        $this->components->twoColumnDetail('<fg=gray>Loyalties added to the staff list</>', (string) count($report->newLoyalties));
        $this->components->bulletList(array_keys($report->newLoyalties));
        $this->components->twoColumnDetail('<fg=gray>Needs a look</>', (string) count($report->notes));
        $this->components->bulletList($report->notes);

        if (! $this->option('dry-run')) {
            $this->components->info("Report saved: storage/app/private/{$path}. Review matches at /staff/import-review.");
        }

        return self::SUCCESS;
    }
}
