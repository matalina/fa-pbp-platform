<?php

namespace App\Support;

use App\Enums\Permission;
use App\Models\Character;
use App\Models\Group;
use App\Models\ImportMatch;
use App\Models\User;
use App\Models\WikiPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the site holds after the upgrade, and whether admin and editing
 * rights sit with exactly the logins config/fa-import.php names.
 */
class UpgradeSummary
{
    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        $count = fn (string $table, ?callable $where = null) => Schema::hasTable($table)
            ? (int) ($where ? $where(DB::table($table)) : DB::table($table))->count()
            : 0;

        $matches = fn (string $kind, array $statuses) => $count('import_matches', fn ($q) => $q->where('kind', $kind)->whereIn('status', $statuses));
        $open = [ImportMatch::SUGGESTED, ImportMatch::UNMATCHED];

        return [
            'Logins' => $count('users', fn ($q) => $q->whereNull('merged_into_id')),
            'Characters' => $count('characters'),
            'Groups' => $count('groups'),
            'Forums and categories' => $count('forums'),
            'Threads' => $count('threads'),
            'Posts' => $count('posts'),
            'Thread subscriptions' => $count('thread_subscriptions'),
            'Files in the library' => $count('uploads'),
            'Files that couldn’t be fetched' => $count('import_fetches', fn ($q) => $q->where('status', 'failed')),
            'Conversations' => $count('conversations'),
            'Private messages' => $count('private_messages'),
            'Wiki pages' => $count('wiki_pages', fn ($q) => $q->where('kind', WikiPage::WIKI)),
            'Past lives' => $count('wiki_pages', fn ($q) => $q->where('kind', WikiPage::WIKI)->where('is_past_life', true)),
            'Bio pages' => $count('wiki_pages', fn ($q) => $q->where('kind', WikiPage::BIO)),
            'Site pages' => $count('wiki_pages', fn ($q) => $q->where('kind', WikiPage::SITE)),
            'Wiki categories' => $count('wiki_categories'),
            'Comments' => $count('comments'),
            'Current Events news threads' => $count('threads', fn ($q) => Schema::hasColumn('threads', 'wp_post_id') ? $q->whereNotNull('wp_post_id') : $q->whereRaw('1 = 0')),
            'Matches to review: logins' => $count('mybb_import_folds', fn ($q) => $q->where('status', 'suggested')),
            'Matches to review: Statistics rows' => $matches(ImportMatch::STATISTICS, $open),
            'Matches to review: bio threads' => $matches(ImportMatch::BIO_THREAD, [ImportMatch::SUGGESTED]),
            'Matches to review: wiki pages' => $matches(ImportMatch::WIKI_PAGE, [ImportMatch::SUGGESTED]),
            'Matches to review: past lives' => $matches(ImportMatch::PAST_LIFE, [ImportMatch::SUGGESTED]),
        ];
    }

    /**
     * Admins must be exactly the logins of the configured MyBB uids
     * (akddev and Ascendancy); the site editors (Thalia and Nox) edit
     * every wiki and site page but are neither admins nor Staff.
     *
     * @return array{lines: list<array{0: string, 1: string}>, problems: list<string>}
     */
    public function roles(): array
    {
        $problems = [];
        $lines = [];

        $admins = User::query()->where('is_admin', true)->orderBy('name')->get();
        $expected = $this->loginsFor((array) config('fa-import.uids.admins', []));

        $lines[] = ['Admins', $admins->pluck('name')->implode(', ') ?: 'none'];

        foreach ($admins->whereNotIn('id', $expected->pluck('id')) as $extra) {
            $problems[] = "{$extra->name} is an admin but isn't one of the admin logins in config/fa-import.php.";
        }

        foreach ($expected->whereNotIn('id', $admins->pluck('id')) as $missing) {
            $problems[] = "{$missing->name} should be an admin but isn't.";
        }

        $staff = Group::query()->where('slug', Group::STAFF)->first();

        foreach ($this->loginsFor((array) config('fa-import.uids.site_editors', [])) as $editor) {
            $editor->flushPermissionCache();
            $edits = $editor->hasPermission(Permission::EditWiki) && $editor->hasPermission(Permission::EditSitePages);
            $lines[] = [$editor->name, $edits ? 'edits the wiki and site pages' : 'can’t edit every page'];

            if (! $edits) {
                $problems[] = "{$editor->name} should edit the wiki and site pages but can't.";
            }

            if ($editor->is_admin) {
                $problems[] = "{$editor->name} should not be an admin.";
            }

            if ($staff !== null && $editor->groups()->whereKey($staff->id)->exists()) {
                $problems[] = "{$editor->name} is in Staff, which gives approval and moderation rights.";
            }
        }

        return ['lines' => $lines, 'problems' => $problems];
    }

    /**
     * The logins that hold these MyBB uids: as the login's own uid, or as
     * the owner of the character with that uid.
     *
     * @param  array<mixed>  $uids
     * @return Collection<int, User>
     */
    private function loginsFor(array $uids): Collection
    {
        $uids = array_map(fn (mixed $uid) => (int) $uid, $uids);
        $owners = Character::query()->whereIn('id', $uids)->whereNotNull('user_id')->pluck('user_id');

        return User::query()->where(fn ($q) => $q->whereIn('mybb_uid', $uids)->orWhereIn('id', $owners))
            ->whereNull('merged_into_id')->orderBy('name')->get()->unique('id')->values();
    }
}
