<?php

namespace App\Forums;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which threads a person may see inside the forums they can view.
 *
 * NSFW: members under 18 (by the birthdate given at sign-up), members who
 * haven't given a birthdate yet, and visitors who aren't logged in never
 * see NSFW-ticked threads anywhere. In other threads they can read, each
 * NSFW-ticked post is replaced by a short notice.
 */
class ThreadVisibility
{
    public const ADULT_AGE = 18;

    public function canSeeNsfw(?User $user): bool
    {
        return $user !== null
            && ! $user->isDeletedMember()
            && $user->birthdate !== null
            && $user->birthdate->age >= self::ADULT_AGE;
    }

    /**
     * @param  Builder<Thread>  $query
     * @return Builder<Thread>
     */
    public function limitThreads(Builder $query, ?User $user, bool $withHidden = false): Builder
    {
        // Moderators also see threads they hid.
        $query->whereIn('threads.visible', $withHidden ? [Thread::VISIBLE, Thread::HIDDEN] : [Thread::VISIBLE]);

        if (! $this->canSeeNsfw($user)) {
            $query->where('threads.is_nsfw', false);
        }

        return $query;
    }

    public function canSeeThread(?User $user, Thread $thread, bool $moderator = false): bool
    {
        return ($thread->visible === Thread::VISIBLE || ($moderator && $thread->visible === Thread::HIDDEN))
            && (! $thread->is_nsfw || $this->canSeeNsfw($user));
    }
}
