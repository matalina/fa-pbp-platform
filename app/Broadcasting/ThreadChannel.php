<?php

namespace App\Broadcasting;

use App\Forums\ForumAccess;
use App\Forums\ThreadVisibility;
use App\Models\Thread;
use App\Models\User;

/**
 * forums.thread.{id}: new replies, live, for people reading the thread.
 * Only those who could open the thread page may listen: the forum's view
 * rules (private forums, groups) and the thread's own (hidden threads for
 * moderators only, NSFW never for under-18s or members without a
 * birthdate).
 */
class ThreadChannel
{
    public function __construct(private ForumAccess $access, private ThreadVisibility $visibility) {}

    public function join(User $user, int $thread): bool
    {
        if ($user->isDeletedMember()) {
            return false;
        }

        $model = Thread::query()->find($thread);

        if ($model === null || $model->moved_to_id !== null) {
            return false;
        }

        $forum = $this->access->find($model->forum_id);

        return $forum !== null
            && $this->access->canView($user, $forum)
            && $this->visibility->canSeeThread($user, $model, $this->access->moderatesForum($user, $forum));
    }
}
