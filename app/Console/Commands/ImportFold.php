<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Staff decisions on suggested folds, kept across import re-runs. A review
 * screen comes with the admin tools; until then this command does it.
 */
class ImportFold extends Command
{
    protected $signature = 'fa:import-fold
        {fold? : The fold id from the import report (first characters of its hash)}
        {--confirm : Keep the groups folded into one login}
        {--reject : Keep the groups as separate logins}';

    protected $description = 'List, confirm or reject logins the MyBB import folded together';

    public function handle(): int
    {
        $folds = DB::table('mybb_import_folds')->orderBy('id')->get();

        if (! $this->argument('fold')) {
            $this->table(['Fold', 'Status', 'MyBB main uids', 'Lead uid'], $folds->map(fn (object $fold) => [
                substr($fold->email_hash, 0, 10), $fold->status, implode(', ', json_decode($fold->master_uids)), $fold->primary_uid,
            ]));

            return self::SUCCESS;
        }

        if ($this->option('confirm') === $this->option('reject')) {
            $this->components->error('Pass exactly one of --confirm or --reject.');

            return self::INVALID;
        }

        $matches = $folds->filter(fn (object $fold) => str_starts_with($fold->email_hash, (string) $this->argument('fold')));

        if ($matches->count() !== 1) {
            $this->components->error($matches->isEmpty() ? 'No fold has that id.' : 'That id matches more than one fold; give more characters.');

            return self::FAILURE;
        }

        $status = $this->option('confirm') ? 'confirmed' : 'rejected';
        DB::table('mybb_import_folds')->where('id', $matches->first()->id)->update(['status' => $status, 'updated_at' => now()]);

        $this->components->info("Fold {$status}. Run fa:import-accounts again to apply it.");

        return self::SUCCESS;
    }
}
