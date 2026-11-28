<?php

namespace App\Online;

use App\Forums\ForumAccess;
use App\Forums\ThreadVisibility;
use App\Models\Character;
use App\Models\Thread;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Who's online, as each viewer may see it: members by account (hidden ones
 * only to staff), guests counted with the page they're on, bots by name.
 * A page in a forum or thread the viewer can't see shows as "Viewing a
 * private area". Also keeps the most-online-at-once record.
 */
class OnlineList
{
    public const PRIVATE_AREA = 'Viewing a private area';

    public function __construct(
        private ForumAccess $access,
        private ThreadVisibility $visibility,
        private SiteSettings $settings,
    ) {}

    /**
     * The footer: counts for everyone, and for signed-in members the names
     * of the members online (hidden ones only to staff, and to themselves).
     * The viewer always counts: they are online right now.
     *
     * @return array{members: int, guests: int, bots: int, names: array<int, array{name: string, url: string, hidden: bool}>|null}
     */
    public function footer(?User $viewer): array
    {
        $snapshot = $this->snapshot();
        $members = $snapshot['members'];
        $signedIn = $viewer !== null && ! $viewer->isDeletedMember();

        if ($signedIn && ! collect($members)->contains('id', $viewer->id)) {
            $members[] = ['id' => $viewer->id, 'name' => $viewer->name, 'url' => $viewer->profileUrl(), 'hidden' => (bool) $viewer->hide_online];
        }

        $staff = $signedIn && $viewer->isStaff();
        $names = $signedIn
            ? array_values(array_map(
                fn (array $m) => ['name' => $m['name'], 'url' => $m['url'], 'hidden' => $m['hidden']],
                array_filter($members, fn (array $m) => ! $m['hidden'] || $staff || $m['id'] === $viewer->id),
            ))
            : null;

        return [
            'members' => count($members),
            'guests' => $snapshot['guests'],
            'bots' => $snapshot['bots'],
            'names' => $names,
        ];
    }

    /**
     * Who is online, counted at most every 30 seconds for the whole site.
     *
     * @return array{members: array<int, array{id: int, name: string, url: string, hidden: bool}>, guests: int, bots: int}
     */
    public function snapshot(): array
    {
        return Cache::remember('online-summary', 30, function () {
            $counts = $this->recent()
                ->selectRaw('kind, count(*) as n')->groupBy('kind')
                ->pluck('n', 'kind');
            $members = User::query()
                ->whereIn('id', $this->recent()->where('kind', 'member')->select('user_id'))
                ->whereNull('deleted_member_at')
                ->orderBy('name')
                ->get(['id', 'name', 'hide_online', 'deleted_member_at'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'url' => $u->profileUrl(), 'hidden' => (bool) $u->hide_online])
                ->values()->all();
            $snapshot = [
                'members' => $members,
                'guests' => (int) ($counts['guest'] ?? 0),
                'bots' => (int) ($counts['bot'] ?? 0),
            ];
            $this->updateRecord(count($members) + $snapshot['guests'] + $snapshot['bots']);

            return $snapshot;
        });
    }

    /**
     * The full list, for signed-in members.
     *
     * @return array{members: array<int, array<string, mixed>>, hiddenMembers: int, guests: array<int, array<string, mixed>>, bots: array<int, array<string, mixed>>, record: array{count: int, at: string|null}, minutes: int}
     */
    public function full(User $viewer): array
    {
        $rows = $this->recent()->orderByDesc('last_seen_at')->get();
        $users = User::query()->whereIn('id', $rows->pluck('user_id')->filter())->get()->keyBy('id');
        $threads = Thread::query()->whereIn('id', $rows->pluck('thread_id')->filter())->get()->keyBy('id');
        $characters = Character::query()->publicProfiles()->whereIn('id', $rows->where('route', 'characters.show')->pluck('subject_id')->filter())->get()->keyBy('id');
        $profiles = User::query()->whereIn('id', $rows->where('route', 'members.show')->pluck('subject_id')->filter())->get()->keyBy('id');
        $staff = $viewer->isStaff();
        $members = [];
        $hidden = 0;

        foreach ($rows->where('kind', 'member') as $row) {
            $user = $users->get($row->user_id);

            if ($user === null || $user->isDeletedMember()) {
                continue;
            }

            if ($user->hide_online && ! $staff && $user->id !== $viewer->id) {
                $hidden++;

                continue;
            }

            $members[] = [
                'name' => $user->name,
                'url' => $user->profileUrl(),
                'hidden' => (bool) $user->hide_online,
                ...$this->place($viewer, (array) $row, $threads, $characters, $profiles),
                'at' => Carbon::parse($row->last_seen_at)->toIso8601String(),
            ];
        }

        $others = fn (string $kind) => $rows->where('kind', $kind)->map(fn (object $row) => [
            'name' => $kind === 'bot' ? (string) $row->bot_name : 'Guest',
            ...$this->place($viewer, (array) $row, $threads, $characters, $profiles),
            'at' => Carbon::parse($row->last_seen_at)->toIso8601String(),
        ])->values()->all();

        return [
            'members' => $members,
            'hiddenMembers' => $hidden,
            'guests' => $others('guest'),
            'bots' => $others('bot'),
            'record' => $this->record(),
            'minutes' => $this->minutes(),
        ];
    }

    /**
     * @return array{count: int, at: string|null}
     */
    public function record(): array
    {
        $record = $this->settings->get('online_record');

        return [
            'count' => (int) (is_array($record) ? ($record['count'] ?? 0) : 0),
            'at' => is_array($record) && is_string($record['at'] ?? null) ? $record['at'] : null,
        ];
    }

    public function minutes(): int
    {
        return (int) config('fa.online.minutes', 15);
    }

    private function updateRecord(int $now): void
    {
        if ($now > $this->record()['count']) {
            $this->settings->set('online_record', ['count' => $now, 'at' => now()->toIso8601String()]);
        }
    }

    /**
     * @return Builder
     */
    private function recent()
    {
        return DB::table('online_visitors')->where('last_seen_at', '>=', now()->subMinutes($this->minutes()));
    }

    /**
     * What the viewer may know of where someone is.
     *
     * @param  array<string, mixed>  $row  an online_visitors row
     * @param  Collection<int, Thread>  $threads
     * @param  Collection<int, Character>  $characters
     * @param  Collection<int, User>  $profiles
     * @return array{where: string, whereUrl: string|null}
     */
    private function place(User $viewer, array $row, Collection $threads, Collection $characters, Collection $profiles): array
    {
        $private = ['where' => self::PRIVATE_AREA, 'whereUrl' => null];

        if ($row['thread_id'] !== null) {
            $thread = $threads->get($row['thread_id']);
            $forum = $thread !== null ? $this->access->find($thread->forum_id) : null;

            if ($thread === null || $forum === null || ! $this->access->canView($viewer, $forum)
                || ! $this->visibility->canSeeThread($viewer, $thread, $this->access->moderatesForum($viewer, $forum))) {
                return $private;
            }

            return ['where' => "Reading {$thread->subject}", 'whereUrl' => $thread->url()];
        }

        if ($row['forum_id'] !== null) {
            $forum = $this->access->find((int) $row['forum_id']);

            return $forum !== null && $this->access->canView($viewer, $forum)
                ? ['where' => "Viewing {$forum->name}", 'whereUrl' => $forum->url()]
                : $private;
        }

        $route = (string) $row['route'];
        $first = explode('/', trim((string) $row['path'], '/'))[0];

        if ($route === 'characters.show') {
            $character = $characters->get($row['subject_id']);

            return $character !== null
                ? ['where' => "Viewing {$character->name}", 'whereUrl' => $character->url()]
                : ['where' => 'Browsing characters', 'whereUrl' => '/characters'];
        }

        if ($route === 'members.show') {
            $profile = $profiles->get($row['subject_id']);

            return $profile !== null && ! $profile->isDeletedMember()
                ? ['where' => "Viewing {$profile->name}’s page", 'whereUrl' => $profile->profileUrl()]
                : ['where' => 'Viewing a member’s page', 'whereUrl' => null];
        }

        if (in_array($first, ['staff', 'admin', 'moderation'], true)) {
            return $viewer->isStaff() || $viewer->can('moderate-any') ? ['where' => 'Using staff tools', 'whereUrl' => null] : $private;
        }

        return match (true) {
            $route === 'home' => ['where' => 'On the home page', 'whereUrl' => '/'],
            $route === 'forums.index' => ['where' => 'Viewing the forum index', 'whereUrl' => '/forums'],
            in_array($route, ['forums.new', 'forums.today'], true) => ['where' => 'Catching up on new posts', 'whereUrl' => null],
            $first === 'forums' => ['where' => 'In the forums', 'whereUrl' => '/forums'],
            $first === 'characters' => ['where' => 'Browsing characters', 'whereUrl' => '/characters'],
            $first === 'wiki' => ['where' => 'In the wiki', 'whereUrl' => '/wiki'],
            $first === 'chat' => ['where' => 'In chat', 'whereUrl' => '/chat'],
            $first === 'search' => ['where' => 'Searching', 'whereUrl' => null],
            $first === 'online' => ['where' => 'Viewing who’s online', 'whereUrl' => '/online'],
            in_array($first, ['login', 'register', 'forgot-password', 'reset-password', 'two-factor-challenge'], true) => ['where' => 'Signing in or joining', 'whereUrl' => null],
            in_array($first, ['settings', 'notifications', 'welcome'], true) => ['where' => 'Looking after their account', 'whereUrl' => null],
            default => ['where' => 'Somewhere on the site', 'whereUrl' => null],
        };
    }
}
