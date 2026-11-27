<?php

namespace App\Console\Commands;

use App\Enums\ApprovalStatus;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Removes sign-ups that never confirmed their email, or that were never
 * approved, after the configured number of days. Approved logins and
 * imported members are never touched.
 */
class PruneSignups extends Command
{
    protected $signature = 'fa:prune-signups {--dry-run : List what would be removed without removing it}';

    protected $description = 'Remove stale sign-ups: unconfirmed email or never approved';

    public function handle(): int
    {
        $unconfirmedBefore = now()->subDays((int) config('fa.signup.unconfirmed_days', 30));
        $unapprovedBefore = now()->subDays((int) config('fa.signup.unapproved_days', 30));

        $stale = User::query()
            ->where('approval_status', '!=', ApprovalStatus::Approved)
            ->where('is_admin', false)
            ->whereNull('deleted_member_at')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->whereNull('email_verified_at')->where('created_at', '<', $unconfirmedBefore))
                ->orWhere(fn (Builder $q) => $q->whereNotNull('email_verified_at')->where('created_at', '<', $unapprovedBefore)))
            ->get();

        foreach ($stale as $user) {
            $this->line(($this->option('dry-run') ? 'Would remove ' : 'Removing ')."#{$user->id} {$user->name}");

            if (! $this->option('dry-run')) {
                $user->delete();
            }
        }

        $this->info(($this->option('dry-run') ? 'Would remove ' : 'Removed ').$stale->count().' stale sign-up(s).');

        return self::SUCCESS;
    }
}
