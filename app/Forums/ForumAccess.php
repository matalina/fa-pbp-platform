<?php

namespace App\Forums;

use App\Enums\ForumAccessLevel;
use App\Enums\Permission;
use App\Models\Forum;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may view and post in which forum.
 *
 * A forum is visible only when it and every forum above it is visible: a
 * private forum hides its sub-forums too. Forum moderators (Staff and
 * anyone with the moderate-forums permission) see and post everywhere.
 *
 * The forum list is small (a few dozen rows), so it's loaded once per
 * instance and answered in memory.
 */
class ForumAccess
{
    /** @var Collection<int, Forum>|null */
    private ?Collection $forums = null;

    /** @var array<int, array<int, array{view: bool, post: bool}>>|null forum id => group id => access */
    private ?array $groupAccess = null;

    /** @var array<int, array<int, int>> user id => group ids */
    private array $userGroups = [];

    /** @var array<int, array<int, int>>|null forum id => moderating group ids */
    private ?array $forumModerators = null;

    /**
     * @return Collection<int, Forum> every active forum, keyed by id, in display order
     */
    public function all(): Collection
    {
        return $this->forums ??= Forum::query()
            ->where('is_active', true)
            ->orderBy('disporder')->orderBy('id')
            ->get()
            ->keyBy('id');
    }

    public function find(int $id): ?Forum
    {
        return $this->all()->get($id);
    }

    /**
     * Moderates every forum: Staff, and groups with the moderate-forums permission.
     */
    public function moderates(?User $user): bool
    {
        return $user !== null && ! $user->isDeletedMember()
            && ($user->isStaff() || $user->hasPermission(Permission::ModerateForums));
    }

    /**
     * Moderates this forum: everywhere-moderators, and groups made
     * moderators of it or of a forum above it.
     */
    public function moderatesForum(?User $user, Forum $forum): bool
    {
        if ($this->moderates($user)) {
            return true;
        }

        if ($user === null || $user->isDeletedMember()) {
            return false;
        }

        $this->forumModerators ??= DB::table('forum_moderators')->get()
            ->groupBy('forum_id')
            ->map(fn (Collection $rows) => $rows->pluck('group_id')->map(fn ($id) => (int) $id)->all())
            ->all();

        if ($this->forumModerators === []) {
            return false;
        }

        $groups = $this->groupsOf($user);

        foreach ([...$forum->ancestorIds(), $forum->id] as $id) {
            if (array_intersect($this->forumModerators[$id] ?? [], $groups) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, int> ids of every forum the person moderates
     */
    public function moderatedIds(?User $user): array
    {
        return $this->all()->filter(fn (Forum $forum) => $this->moderatesForum($user, $forum))->keys()->all();
    }

    public function moderatesAny(?User $user): bool
    {
        return $this->moderates($user) || $this->moderatedIds($user) !== [];
    }

    private function archivedAbove(Forum $forum): bool
    {
        foreach ($forum->ancestorIds() as $id) {
            if ($this->find($id)?->is_archived) {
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

    public function canView(?User $user, Forum $forum): bool
    {
        // Inactive and archived forums (the old Biographies forum) are for moderators only.
        if (! $forum->is_active || $forum->is_archived || $this->archivedAbove($forum)) {
            return $this->moderates($user);
        }

        // A forum's moderators see it, whoever else may.
        if ($this->moderatesForum($user, $forum)) {
            return true;
        }

        foreach ([...$forum->ancestorIds(), $forum->id] as $id) {
            $current = $id === $forum->id ? $forum : $this->find($id);

            if ($current === null || ! $this->canViewOne($user, $current)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the member can start threads and reply here: an approved
     * account, a forum (not a category) that is open, and post access.
     */
    public function canPost(?User $user, Forum $forum): bool
    {
        if ($user === null || ! $user->isApproved() || $forum->isCategory() || ! $this->canView($user, $forum)) {
            return false;
        }

        if ($this->moderatesForum($user, $forum)) {
            return true;
        }

        if (! $forum->is_open) {
            return false;
        }

        return match ($forum->post_access) {
            ForumAccessLevel::Groups => $this->groupAllows($user, $forum, 'post'),
            default => true,
        };
    }

    /**
     * @return array<int, int> ids of every forum the person can see
     */
    public function visibleIds(?User $user): array
    {
        return $this->all()
            ->filter(fn (Forum $forum) => $this->canView($user, $forum))
            ->keys()
            ->all();
    }

    /**
     * @return Collection<int, Forum> visible direct children of a forum (or of the top level)
     */
    public function visibleChildren(?User $user, ?Forum $parent): Collection
    {
        return $this->all()
            ->filter(fn (Forum $forum) => $forum->parent_id === $parent?->id && $this->canView($user, $forum))
            ->values();
    }

    /**
     * @return array<int, int> a forum id and the ids of every forum below it
     */
    public function withDescendants(Forum $forum): array
    {
        return $this->all()
            ->filter(fn (Forum $other) => $other->id === $forum->id
                || in_array($forum->id, $other->ancestorIds(), true))
            ->keys()
            ->all();
    }

    private function canViewOne(?User $user, Forum $forum): bool
    {
        if ($this->moderates($user)) {
            return true;
        }

        return match ($forum->view_access) {
            ForumAccessLevel::Everyone => true,
            ForumAccessLevel::Members => $user !== null && ! $user->isDeletedMember(),
            ForumAccessLevel::Groups => $user !== null && $this->groupAllows($user, $forum, 'view'),
        };
    }

    private function groupAllows(User $user, Forum $forum, string $what): bool
    {
        $this->groupAccess ??= DB::table('forum_group_access')->get()
            ->groupBy('forum_id')
            ->map(fn (Collection $rows) => $rows->mapWithKeys(fn (object $row) => [
                (int) $row->group_id => ['view' => (bool) $row->can_view, 'post' => (bool) $row->can_post],
            ])->all())
            ->all();

        foreach ($this->groupsOf($user) as $groupId) {
            if ($this->groupAccess[$forum->id][$groupId][$what] ?? false) {
                return true;
            }
        }

        return false;
    }
}
