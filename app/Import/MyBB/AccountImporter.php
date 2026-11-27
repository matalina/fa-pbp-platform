<?php

namespace App\Import\MyBB;

use App\Auth\LegacyPasswords;
use App\Enums\ApprovalStatus;
use App\Enums\CharacterStatus;
use App\Enums\Permission;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Imports MyBB accounts and characters into logins and characters.
 *
 * Re-runnable: characters are matched by id (their MyBB uid) and logins by
 * mybb_uid. Things members or staff changed on the new site are kept:
 * a password set here, a renamed account, a retired character, speech
 * colours, extra group memberships and fold decisions.
 */
class AccountImporter
{
    public const SITE_EDITORS = 'site-editors';

    /** MyBB stored whole-hour offsets; these zones are offered for members to confirm. */
    private const TIMEZONES = [
        '-10' => 'Pacific/Honolulu', '-9' => 'America/Anchorage', '-8' => 'America/Los_Angeles',
        '-7' => 'America/Denver', '-6' => 'America/Chicago', '-5' => 'America/New_York',
        '-4' => 'America/Halifax', '-3' => 'America/Sao_Paulo', '-2' => 'Atlantic/South_Georgia',
        '-1' => 'Atlantic/Azores', '1' => 'Europe/Paris', '2' => 'Europe/Helsinki',
        '3' => 'Europe/Moscow', '4' => 'Asia/Dubai', '5' => 'Asia/Karachi', '5.5' => 'Asia/Kolkata',
        '6' => 'Asia/Dhaka', '7' => 'Asia/Bangkok', '8' => 'Asia/Singapore', '9' => 'Asia/Tokyo',
        '10' => 'Australia/Sydney', '11' => 'Pacific/Noumea', '12' => 'Pacific/Auckland',
        '13' => 'Pacific/Tongatapu',
    ];

    public function __construct(private LoginPlanner $planner) {}

    public function run(SourceData $source, bool $dryRun = false): ImportReport
    {
        $report = new ImportReport;
        $config = config('fa-import.uids');
        $rows = $source->users();

        $report->count('mybb_rows', count($rows));
        $report->count('homebrew_hashes', count(array_filter($rows, fn ($r) => ($r['passwordconverttype'] ?? '') === LegacyPasswords::HOMEBREW)));

        foreach (['account_only', 'admins', 'staff', 'site_editors'] as $list) {
            foreach ($config[$list] as $uid) {
                if (! isset($rows[$uid])) {
                    $report->unmatched("Configured {$list} uid #{$uid} is not in MyBB.");
                }
            }
        }

        $statuses = DB::table('mybb_import_folds')->pluck('status', 'email_hash')->all();
        $plan = $this->planner->plan($rows, $config['account_only'], $statuses);
        array_map(fn (string $line) => $report->unmatched($line), $plan->unmatched);

        DB::beginTransaction();

        try {
            $this->recordFolds($plan);
            $logins = $this->writeLogins($plan, $rows, $source->wordpressUsers(), $config, $report);
            $this->writeCharacters($plan, $rows, $logins, $report);
            $this->removeStaleLogins($plan, $report);
            $this->writeGroups($this->loginsByUid($plan, $logins), $config, $report);

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $report->folds = array_map(fn (array $fold) => [
            ...$fold,
            'names' => array_map(fn (int $uid) => $rows[$uid]['username'], $fold['masters']),
            'login' => $rows[$fold['primary']]['username'],
        ], $plan->folds);
        $report->count('groups', count(array_unique(array_merge(...array_map(fn (PlannedLogin $l) => $l->masters, $plan->logins)))));
        $report->count('logins', count($plan->logins));
        $report->count('shared_characters', count($plan->shared));

        return $report;
    }

    private function recordFolds(LoginPlan $plan): void
    {
        foreach ($plan->folds as $fold) {
            $existing = DB::table('mybb_import_folds')->where('email_hash', $fold['email_hash'])->first();
            $values = ['master_uids' => json_encode($fold['masters']), 'primary_uid' => $fold['primary'], 'updated_at' => now()];

            $existing
                ? DB::table('mybb_import_folds')->where('id', $existing->id)->update($values)
                : DB::table('mybb_import_folds')->insert([...$values, 'email_hash' => $fold['email_hash'], 'created_at' => now()]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<array{user_login: string, user_email: string, display_name: string}>  $wordpress
     * @param  array<string, list<int>>  $config
     * @return array<int, User> planned login key => login
     */
    private function writeLogins(LoginPlan $plan, array $rows, array $wordpress, array $config, ImportReport $report): array
    {
        $wordpressFor = $this->matchWordpress($plan, $rows, $wordpress, $report);
        $logins = [];

        foreach ($plan->logins as $planned) {
            $row = $rows[$planned->key];
            $user = User::where('mybb_uid', $planned->key)->first() ?? new User;
            $created = ! $user->exists;

            if ($user->isDeletedMember()) {
                $logins[$planned->key] = $user;
                $report->count('logins_deleted_members');

                continue;
            }

            $wp = $wordpressFor[$planned->key] ?? null;

            if ($created || $user->name_changed_at === null) {
                $user->name = $this->uniqueName($wp['user_login'] ?? $row['username'], $user, $planned->key, $report);
            }

            $email = $planned->email;
            if ($email !== null && User::where('email', $email)->where('id', '!=', $user->id ?? 0)->exists()) {
                $report->unmatched("Login #{$planned->key}: email already used by another login; left empty for staff.");
                $email = null;
            }
            if ($email === null && $planned->foldHash !== null) {
                $report->unmatched("Login {$row['username']} (#{$planned->key}) was kept apart from a rejected fold and has no email yet.");
            }

            $regdate = Carbon::createFromTimestamp((int) $row['regdate']);
            $user->forceFill([
                'mybb_uid' => $planned->key,
                'email' => $email,
                'email_verified_at' => $user->email_verified_at ?? ($email ? now() : null),
                'approval_status' => ApprovalStatus::Approved,
                'approved_at' => $user->approved_at ?? $regdate,
                'is_admin' => array_intersect($planned->masters, $config['admins']) !== [],
                'timezone' => $user->timezone ?? (self::TIMEZONES[(string) $row['timezone']] ?? null),
            ]);

            if ($planned->accountOnly) {
                $user->forceFill(['avatar' => $row['avatar'] ?: null, 'signature' => $row['signature'] ?: null]);
            }

            if ($user->password === null) {
                $user->forceFill($this->legacyFields($row));
            }

            if ($created) {
                $user->created_at = $regdate;
            }

            $user->save();
            $report->count($created ? 'logins_created' : 'logins_updated');
            $logins[$planned->key] = $user;
        }

        return $logins;
    }

    /**
     * WordPress accounts matched to logins: by email, or failing that by
     * name (their login or display name) against the MyBB names.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<array{user_login: string, user_email: string, display_name: string}>  $wordpress
     * @return array<int, array{user_login: string, user_email: string, display_name: string}> planned login key => WordPress user
     */
    private function matchWordpress(LoginPlan $plan, array $rows, array $wordpress, ImportReport $report): array
    {
        $matches = [];

        foreach ($wordpress as $wp) {
            $key = null;
            $email = LoginPlanner::normaliseEmail($wp['user_email']);

            foreach ($plan->logins as $planned) {
                if ($email !== '' && $planned->email === $email) {
                    $key = $planned->key;
                }
            }

            if ($key === null) {
                $names = array_filter([mb_strtolower($wp['user_login']), mb_strtolower($wp['display_name'])]);
                foreach ($rows as $uid => $row) {
                    if (in_array(mb_strtolower((string) $row['username']), $names, true)) {
                        $key = $plan->loginFor($uid)->key
                            ?? (in_array($uid, array_map(fn (PlannedLogin $l) => $l->key, $plan->logins), true) ? $uid : null);
                        break;
                    }
                }
            }

            if ($key === null) {
                $report->unmatched("WordPress user {$wp['user_login']} matches no login.");

                continue;
            }

            $matches[$key] = $wp;
            $report->wordpressEditors[] = $key;
        }

        return $matches;
    }

    private function uniqueName(string $wanted, User $user, int $key, ImportReport $report): string
    {
        $taken = fn (string $name) => User::where('name_key', User::keyFor($name))->where('id', '!=', $user->id ?? 0)->exists();

        if (! $taken($wanted)) {
            return $wanted;
        }

        $report->unmatched("Account name {$wanted} was taken; login #{$key} was named \"{$wanted} ({$key})\".");

        return "{$wanted} ({$key})";
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{legacy_password: ?string, legacy_salt: ?string, legacy_password_type: ?string}
     */
    private function legacyFields(array $row): array
    {
        if (($row['password'] ?? '') !== '') {
            return ['legacy_password' => $row['password'], 'legacy_salt' => $row['salt'], 'legacy_password_type' => LegacyPasswords::MYBB];
        }

        if (($row['passwordconverttype'] ?? '') === LegacyPasswords::HOMEBREW && ($row['passwordconvert'] ?? '') !== '') {
            return ['legacy_password' => $row['passwordconvert'], 'legacy_salt' => null, 'legacy_password_type' => LegacyPasswords::HOMEBREW];
        }

        return ['legacy_password' => null, 'legacy_salt' => null, 'legacy_password_type' => null];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, User>  $logins
     */
    private function writeCharacters(LoginPlan $plan, array $rows, array $logins, ImportReport $report): void
    {
        $accountOnly = config('fa-import.uids.account_only');

        foreach ($rows as $uid => $row) {
            if (in_array($uid, $accountOnly, true)) {
                continue;
            }

            $shared = in_array($uid, $plan->shared, true);
            $owner = $shared ? null : $logins[$plan->loginFor($uid)->key ?? 0] ?? null;

            if (! $shared && $owner === null) {
                $report->unmatched("Character #{$uid} has no login.");
            }

            $character = Character::find($uid) ?? new Character;
            $created = ! $character->exists;
            [$first, $last] = self::splitName((string) $row['username']);
            $regdate = Carbon::createFromTimestamp((int) $row['regdate']);

            $character->forceFill([
                'id' => $uid,
                'user_id' => $owner?->id,
                'first_name' => $first,
                'last_name' => $last,
                // A character retired on the new site stays retired.
                'status' => $character->status === CharacterStatus::Retired ? CharacterStatus::Retired : CharacterStatus::Approved,
                'is_shared' => $shared,
                'avatar' => $row['avatar'] ?: null,
                'signature' => $row['signature'] ?: null,
                'mybb_as_uid' => (int) $row['as_uid'],
                'approved_at' => $character->approved_at ?? $regdate,
                // A deleted member's characters never get an old password back.
                ...($owner?->isDeletedMember() ? [] : $this->legacyFields($row)),
            ]);

            if ($created) {
                $character->created_at = $regdate;
            }

            $character->save();
            $report->count($created ? 'characters_created' : 'characters_updated');
        }
    }

    /**
     * A login left over from an earlier run (for example, a fold staff have
     * since confirmed) is removed if nobody has used it; otherwise reported.
     */
    private function removeStaleLogins(LoginPlan $plan, ImportReport $report): void
    {
        $keys = array_map(fn (PlannedLogin $login) => $login->key, $plan->logins);

        User::whereNotNull('mybb_uid')->whereNotIn('mybb_uid', $keys)->get()
            ->each(function (User $user) use ($report) {
                if ($user->password === null && $user->characters()->doesntExist()) {
                    $user->delete();
                    $report->count('logins_removed');
                } else {
                    $report->unmatched("Login {$user->name} (#{$user->mybb_uid}) is no longer in the plan but has been used; staff should merge it.");
                }
            });
    }

    /**
     * Every MyBB uid (main account, character or account-only) mapped to its login.
     *
     * @param  array<int, User>  $logins
     * @return array<int, User>
     */
    private function loginsByUid(LoginPlan $plan, array $logins): array
    {
        $map = [];
        foreach ($plan->logins as $planned) {
            foreach ([$planned->key, ...$planned->masters, ...$planned->characters] as $uid) {
                $map[$uid] = $logins[$planned->key];
            }
        }

        return $map;
    }

    /**
     * @param  array<int, User>  $loginsByUid
     * @param  array<string, list<int>>  $config
     */
    private function writeGroups(array $loginsByUid, array $config, ImportReport $report): void
    {
        $siteEditors = Group::firstOrCreate(
            ['slug' => self::SITE_EDITORS],
            ['name' => 'Site editors', 'description' => 'Can edit every main site page.'],
        );
        $siteEditors->grant(Permission::EditSitePages);

        $members = [
            Group::STAFF => $config['staff'],
            Group::WIKI_EDITORS => [...$report->wordpressEditors, ...$config['site_editors']],
            self::SITE_EDITORS => $config['site_editors'],
        ];

        foreach ($members as $slug => $uids) {
            $group = Group::where('slug', $slug)->firstOrFail();
            $users = collect($uids)->map(fn (int $uid) => $loginsByUid[$uid] ?? null)
                ->filter(fn (?User $user) => $user !== null && ! $user->isDeletedMember())
                ->unique('id');
            $group->members()->syncWithoutDetaching($users->pluck('id'));
            $report->groupMembers[$group->name] = $users->map(fn (User $user) => $user->name)->sort()->values()->all();
        }

        $report->groupMembers['Admins'] = collect($loginsByUid)->unique('id')
            ->filter(fn (User $user) => $user->is_admin)
            ->map(fn (User $user) => $user->name)
            ->sort()->values()->all();
    }

    /**
     * MyBB names are one field; the profile has first and last name.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function splitName(string $name): array
    {
        $parts = explode(' ', (string) preg_replace('/\s+/u', ' ', trim($name)), 2);

        return [$parts[0], $parts[1] ?? null];
    }
}
