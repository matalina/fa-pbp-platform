<?php

namespace App\Moderation;

use App\Models\MemberSuspension;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Site-wide suspensions and bans. A suspension stops a member posting
 * (forums and comments), chatting or sending private messages, for a set
 * time or until lifted; they can still sign in and read. A ban stops the
 * login signing in at all. Staff use them; nobody can suspend or ban
 * themselves, and only admins can act on staff or other admins.
 */
class Suspensions
{
    /** How long a suspension can run, in days (null: until lifted). */
    public const LENGTHS = ['1' => 1, '3' => 3, '7' => 7, '14' => 14, '30' => 30, 'lifted' => null];

    /** @var array<int, Collection<int, MemberSuspension>> */
    private array $active = [];

    public function __construct(private ModerationLog $log) {}

    /**
     * @return Collection<int, MemberSuspension>
     */
    public function active(User $user): Collection
    {
        return $this->active[$user->id] ??= MemberSuspension::query()->where('user_id', $user->id)->active()
            ->orderByRaw('until is null desc')->orderByDesc('until')->get();
    }

    /**
     * The suspension that stops this member doing this, if any.
     */
    public function blocking(?User $user, string $scope): ?MemberSuspension
    {
        if ($user === null) {
            return null;
        }

        return $this->active($user)->first(fn (MemberSuspension $s) => $s->covers($scope));
    }

    /**
     * The line shown to a suspended member.
     */
    public function message(MemberSuspension $suspension, string $scope, ?string $timezone = null): string
    {
        $what = match ($scope) {
            'posting' => 'posting',
            'chat' => 'chat',
            default => 'private messages',
        };

        return $suspension->until !== null
            ? "Staff suspended you from {$what} until ".$suspension->until->copy()->setTimezone($timezone ?: 'UTC')->format('j M Y, H:i').'.'
            : "Staff suspended you from {$what} until they lift it.";
    }

    /**
     * One line for the banner across the site, or null.
     */
    public function summary(?User $user): ?string
    {
        if ($user === null || ! Schema::hasTable('member_suspensions')) {
            return null;
        }

        $active = $this->active($user);

        if ($active->isEmpty()) {
            return null;
        }

        $scopes = $active->flatMap(fn (MemberSuspension $s) => $s->scopes())->unique()->values()->all();
        $names = array_map(fn (string $s) => $s === 'messages' ? 'private messages' : $s, $scopes);
        $last = array_pop($names);
        $list = $names === [] ? $last : implode(', ', $names).' and '.$last;
        $open = $active->contains(fn (MemberSuspension $s) => $s->until === null);
        $until = $active->max('until');

        return $open || $until === null
            ? "Staff suspended you from {$list} until they lift it. You can still read everything."
            : "Staff suspended you from {$list} until ".Carbon::parse($until)->setTimezone($user->timezone ?: 'UTC')->format('j M Y, H:i').'. You can still read everything.';
    }

    /**
     * Why $by can't suspend or ban $member, or null if they can.
     */
    public function refusal(User $by, User $member): ?string
    {
        return match (true) {
            $by->id === $member->id => 'You can’t suspend or ban yourself.',
            $member->isDeletedMember() => 'This account has been deleted.',
            $member->merged_into_id !== null => 'This old login has been merged into another account.',
            ($member->is_admin || $member->isStaff()) && ! $by->is_admin => 'Only an admin can suspend or ban staff.',
            $member->is_admin => 'Admins can’t be suspended or banned. Take away admin rights on the server first.',
            default => null,
        };
    }

    /**
     * @param  list<string>  $scopes
     */
    public function suspend(User $by, User $member, array $scopes, ?int $days, ?string $reason): MemberSuspension
    {
        $scopes = array_values(array_intersect(MemberSuspension::SCOPES, $scopes));

        $suspension = MemberSuspension::create([
            'user_id' => $member->id,
            'posting' => in_array('posting', $scopes, true),
            'chat' => in_array('chat', $scopes, true),
            'messages' => in_array('messages', $scopes, true),
            'until' => $days !== null ? now()->addDays($days) : null,
            'reason' => $this->clean($reason),
            'created_by' => $by->id,
        ]);

        unset($this->active[$member->id]);

        $this->log->record($by, 'member.suspend', null, $reason, [
            'suspension_id' => $suspension->id,
            'scopes' => $scopes,
            'until' => $suspension->until?->toIso8601String(),
        ], $member->id);

        return $suspension;
    }

    public function lift(User $by, MemberSuspension $suspension): void
    {
        if ($suspension->lifted_at !== null) {
            return;
        }

        $suspension->forceFill(['lifted_at' => now(), 'lifted_by' => $by->id])->save();
        unset($this->active[$suspension->user_id]);

        $this->log->record($by, 'member.lift', null, null, ['suspension_id' => $suspension->id, 'scopes' => $suspension->scopes()], $suspension->user_id);
    }

    /**
     * Bans the login and signs it out everywhere.
     */
    public function ban(User $by, User $member, ?string $reason): void
    {
        $member->forceFill([
            'banned_at' => now(),
            'ban_reason' => $this->clean($reason),
            'banned_by' => $by->id,
            'remember_token' => null,
        ])->save();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $member->id)->delete();
        }

        $this->log->record($by, 'member.ban', null, $reason, [], $member->id);
    }

    public function unban(User $by, User $member): void
    {
        $member->forceFill(['banned_at' => null, 'ban_reason' => null, 'banned_by' => null])->save();
        $this->log->record($by, 'member.unban', null, null, [], $member->id);
    }

    private function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : mb_substr($text, 0, 1000);
    }
}
