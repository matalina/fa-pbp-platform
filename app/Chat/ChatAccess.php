<?php

namespace App\Chat;

use App\Enums\ApprovalStatus;
use App\Enums\ForumAccessLevel;
use App\Enums\Permission;
use App\Models\ChatChannel;
use App\Models\ChatRestriction;
use App\Models\User;
use App\Moderation\Suspensions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may read, speak in and moderate which chat channel.
 *
 * Chat is for signed-in members only. A channel is either open to every
 * member or to chosen groups (read and speak separately), as forums are.
 * Staff and holders of the moderate-chat permission moderate every
 * channel; a group can also be made moderator of chosen channels.
 * Approved accounts speak wherever the channel allows; an account still
 * waiting for approval speaks only in the main OOC channel (the default
 * channel, when it's OOC), as itself. A moderator can mute someone in a channel
 * (they read but can't speak) or remove them (they can't open it), for a
 * set time or until lifted; moderators themselves are never shut out.
 */
class ChatAccess
{
    /** @var Collection<int, ChatChannel>|null */
    private ?Collection $channels = null;

    /** @var array<int, array<int, array{view: bool, post: bool}>>|null */
    private ?array $groupAccess = null;

    /** @var array<int, array<int, int>>|null channel id => moderating group ids */
    private ?array $channelModerators = null;

    /** @var array<int, array<int, int>> */
    private array $userGroups = [];

    /** @var array<string, ChatRestriction|null> */
    private array $restrictions = [];

    /**
     * @return Collection<int, ChatChannel> every channel, keyed by id, in sidebar order
     */
    public function all(): Collection
    {
        return $this->channels ??= ChatChannel::query()
            ->leftJoin('chat_categories', 'chat_categories.id', '=', 'chat_channels.category_id')
            ->orderByRaw('chat_categories.position IS NULL')
            ->orderBy('chat_categories.position')
            ->orderBy('chat_channels.position')
            ->orderBy('chat_channels.id')
            ->select('chat_channels.*')
            ->get()
            ->keyBy('id');
    }

    public function find(int $id): ?ChatChannel
    {
        return $this->all()->get($id);
    }

    public function findBySlug(string $slug): ?ChatChannel
    {
        return $this->all()->first(fn (ChatChannel $channel) => $channel->slug === $slug);
    }

    /**
     * Where everyone lands at /chat (and where FAbot announces new posts).
     */
    public function defaultChannel(): ?ChatChannel
    {
        return $this->all()->first(fn (ChatChannel $channel) => $channel->is_default);
    }

    /**
     * Moderates every channel: Staff and the moderate-chat permission.
     */
    public function moderates(?User $user): bool
    {
        return $user !== null && ! $user->isDeletedMember()
            && ($user->isStaff() || $user->hasPermission(Permission::ModerateChat));
    }

    public function moderatesChannel(?User $user, ChatChannel $channel): bool
    {
        if ($this->moderates($user)) {
            return true;
        }

        if ($user === null || $user->isDeletedMember()) {
            return false;
        }

        $this->channelModerators ??= DB::table('chat_channel_moderators')->get()
            ->groupBy('channel_id')
            ->map(fn (Collection $rows) => $rows->pluck('group_id')->map(fn ($id) => (int) $id)->all())
            ->all();

        return array_intersect($this->channelModerators[$channel->id] ?? [], $this->groupsOf($user)) !== [];
    }

    /**
     * @return array<int, int>
     */
    public function moderatedIds(?User $user): array
    {
        return $this->all()->filter(fn (ChatChannel $channel) => $this->moderatesChannel($user, $channel))->keys()->all();
    }

    public function moderatesAny(?User $user): bool
    {
        return $this->moderates($user) || $this->moderatedIds($user) !== [];
    }

    public function canView(?User $user, ChatChannel $channel): bool
    {
        if ($user === null || $user->isDeletedMember()) {
            return false;
        }

        if ($this->moderatesChannel($user, $channel)) {
            return true;
        }

        if ($this->restriction($user, $channel, ChatRestriction::REMOVE) !== null) {
            return false;
        }

        return $channel->view_access !== ForumAccessLevel::Groups || $this->groupAllows($user, $channel, 'view');
    }

    /**
     * Whether the member may speak here at all (as anyone).
     */
    public function canPost(?User $user, ChatChannel $channel): bool
    {
        return $this->whyNotPost($user, $channel) === null;
    }

    /**
     * Why the member can't speak here, in a short line for the page, or
     * null when they can.
     */
    public function whyNotPost(?User $user, ChatChannel $channel): ?string
    {
        if ($user === null || ! $this->canView($user, $channel)) {
            return 'You can’t speak in this channel.';
        }

        if (! $user->isApproved() && ! $this->opensToWaiting($user, $channel)) {
            $main = $this->mainOocChannel();

            return $main !== null && $user->approval_status === ApprovalStatus::Pending
                ? "Until staff approve your account, you can chat in {$main->name}."
                : 'You can chat once staff approve your account.';
        }

        // A site-wide suspension from chat (staff can't be suspended).
        $suspension = app(Suspensions::class)->blocking($user, 'chat');

        if ($suspension !== null) {
            return app(Suspensions::class)->message($suspension, 'chat', $user->timezone);
        }

        if ($this->moderatesChannel($user, $channel)) {
            return null;
        }

        $mute = $this->restriction($user, $channel, ChatRestriction::MUTE);

        if ($mute !== null) {
            return $mute->until !== null
                ? 'A moderator muted you here until '.$mute->until->setTimezone($user->timezone ?: 'UTC')->format('j M H:i').'.'
                : 'A moderator muted you here.';
        }

        if ($channel->post_access === ForumAccessLevel::Groups && ! $this->groupAllows($user, $channel, 'post')) {
            return 'Only some groups can speak in this channel.';
        }

        return null;
    }

    /**
     * The main OOC channel: the default channel (where everyone lands at
     * /chat), unless staff made an IC channel the default.
     */
    public function mainOocChannel(): ?ChatChannel
    {
        $default = $this->defaultChannel();

        return $default !== null && ! $default->is_ic ? $default : null;
    }

    /**
     * An account waiting for approval may speak, as itself, in the main
     * OOC channel only. Rejected accounts may not.
     */
    private function opensToWaiting(User $user, ChatChannel $channel): bool
    {
        return $user->approval_status === ApprovalStatus::Pending
            && $this->mainOocChannel()?->id === $channel->id;
    }

    /**
     * @return Collection<int, ChatChannel>
     */
    public function visibleTo(?User $user): Collection
    {
        return $this->all()->filter(fn (ChatChannel $channel) => $this->canView($user, $channel));
    }

    public function restriction(User $user, ChatChannel $channel, string $kind): ?ChatRestriction
    {
        $key = "{$user->id}:{$channel->id}:{$kind}";

        if (! array_key_exists($key, $this->restrictions)) {
            $this->restrictions[$key] = ChatRestriction::query()->active()
                ->where('channel_id', $channel->id)->where('user_id', $user->id)->where('kind', $kind)
                ->latest('id')->first();
        }

        return $this->restrictions[$key];
    }

    /**
     * Forget what was loaded (after staff change channels or a moderator acts).
     */
    public function flush(): void
    {
        $this->channels = null;
        $this->groupAccess = null;
        $this->channelModerators = null;
        $this->userGroups = [];
        $this->restrictions = [];
    }

    private function groupAllows(User $user, ChatChannel $channel, string $what): bool
    {
        $this->groupAccess ??= DB::table('chat_channel_group_access')->get()
            ->groupBy('channel_id')
            ->map(fn (Collection $rows) => $rows->mapWithKeys(fn (object $row) => [
                (int) $row->group_id => ['view' => (bool) $row->can_view, 'post' => (bool) $row->can_post],
            ])->all())
            ->all();

        foreach ($this->groupsOf($user) as $groupId) {
            if ($this->groupAccess[$channel->id][$groupId][$what] ?? false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, int>
     */
    private function groupsOf(User $user): array
    {
        return $this->userGroups[$user->id] ??= $user->groups()->pluck('groups.id')->map(fn ($id) => (int) $id)->all();
    }
}
