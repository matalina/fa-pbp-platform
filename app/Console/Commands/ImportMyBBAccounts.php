<?php

namespace App\Console\Commands;

use App\Import\MyBB\AccountImporter;
use App\Import\MyBB\SourceData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * php artisan fa:import-accounts [--dry-run]
 *
 * Builds logins and characters from MyBB's users table. Safe to run again:
 * see AccountImporter for what a re-run keeps.
 */
class ImportMyBBAccounts extends Command
{
    protected $signature = 'fa:import-accounts
        {--dry-run : Work everything out and report, but save nothing}
        {--json : Print the report as JSON}';

    protected $description = 'Import MyBB accounts and characters into logins and characters, with a report';

    public function handle(AccountImporter $importer): int
    {
        $report = $importer->run(SourceData::fromConfig(), (bool) $this->option('dry-run'));
        $data = $report->toArray();
        $json = (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $path = 'import/accounts-'.now()->format('Ymd-His').'.json';
        if (! $this->option('dry-run')) {
            Storage::disk('local')->put($path, $json);
        }

        if ($this->option('json')) {
            $this->line($json);

            return self::SUCCESS;
        }

        $this->components->info(($this->option('dry-run') ? 'Dry run: nothing saved. ' : '').'MyBB accounts import');

        $this->components->twoColumnDetail('<fg=gray>Counts</>');
        foreach ([
            'mybb_rows' => 'MyBB user rows read',
            'groups' => 'Account groups (Account Switcher mains + unattached)',
            'logins' => 'Logins after folding',
            'logins_created' => 'Logins created',
            'logins_updated' => 'Logins updated',
            'logins_removed' => 'Leftover logins removed',
            'logins_deleted_members' => 'Deleted members left untouched',
            'characters_created' => 'Characters created',
            'characters_updated' => 'Characters updated',
            'shared_characters' => 'Shared NPC characters',
            'homebrew_hashes' => 'Accounts with only a pre-2018 password hash',
        ] as $key => $label) {
            $this->components->twoColumnDetail($label, (string) $report->get($key));
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Folds (logins sharing an email)</>', count($report->folds).' — confirm or reject with fa:import-fold');
        foreach ($data['folds'] as $fold) {
            $this->components->twoColumnDetail(
                "[{$fold['id_hash']}] {$fold['login']}",
                $fold['status'].': '.implode(' + ', $fold['groups']),
            );
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Groups</>');
        foreach ($report->groupMembers as $group => $names) {
            $this->components->twoColumnDetail($group, implode(', ', $names) ?: '—');
        }

        $this->newLine();
        $this->components->twoColumnDetail('<fg=gray>Needs a look</>', (string) count($report->unmatched));
        foreach ($report->unmatched as $line) {
            $this->components->bulletList([$line]);
        }

        if (! $this->option('dry-run')) {
            $this->components->info("Report saved to storage/app/private/{$path}");
        }

        return self::SUCCESS;
    }
}
