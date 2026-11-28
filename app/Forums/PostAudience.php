<?php

namespace App\Forums;

use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

/**
 * Whether a member may see a post, for anything that tells them about it
 * outside the thread page: notifications, mentions, search, live alerts.
 *
 * Never: private forums they can't view, hidden or deleted posts and
 * threads, moved-thread stubs, and NSFW threads or posts for members under
 * 18 or without a birthdate. Deleted members see nothing.
 */
class PostAudience
{
    public function __construct(private ForumAccess $access, private ThreadVisibility $visibility) {}

    public function canSee(?User $user, Post $post, ?Thread $thread = null): bool
    {
        if ($user === null || $user->isDeletedMember()) {
            return false;
        }

        $thread ??= $post->thread;
        $forum = $this->access->find($post->forum_id);

        return $forum !== null
            && (int) $post->getAttribute('visible') === Post::VISIBLE
            && $thread->visible === Thread::VISIBLE
            && $thread->moved_to_id === null
            && $this->access->canView($user, $forum)
            && (! ($post->is_nsfw || $thread->is_nsfw) || $this->visibility->canSeeNsfw($user));
    }

    public function canSeeThread(?User $user, Thread $thread): bool
    {
        if ($user === null || $user->isDeletedMember()) {
            return false;
        }

        $forum = $this->access->find($thread->forum_id);

        return $forum !== null
            && $thread->visible === Thread::VISIBLE
            && $thread->moved_to_id === null
            && $this->access->canView($user, $forum)
            && (! $thread->is_nsfw || $this->visibility->canSeeNsfw($user));
    }
}
