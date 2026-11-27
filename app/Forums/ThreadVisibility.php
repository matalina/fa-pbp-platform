<?php

namespace App\Forums;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which threads a person may see inside the forums they can view.
 */
class ThreadVisibility
{
    /**
     * @param  Builder<Thread>  $query
     * @return Builder<Thread>
     */
    public function limitThreads(Builder $query, ?User $user): Builder
    {
        return $query->where('threads.visible', Thread::VISIBLE);
    }

    public function canSeeThread(?User $user, Thread $thread): bool
    {
        return $thread->visible === Thread::VISIBLE;
    }
}
