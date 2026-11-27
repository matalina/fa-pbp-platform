<?php

namespace App\Forums;

use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Thread subscriptions. Subscribing is always the member's choice: the
 * account setting "subscribe to threads I post in" is off until they turn
 * it on, and a thread's own Subscribe / Unsubscribe toggle overrides it and
 * sticks. (The notifications themselves arrive in a later phase.)
 */
class Subscriptions
{
    public function isSubscribed(User $user, Thread $thread): bool
    {
        return (bool) DB::table('thread_subscriptions')
            ->where('user_id', $user->id)->where('thread_id', $thread->id)
            ->value('subscribed');
    }

    public function set(User $user, Thread $thread, bool $subscribed): void
    {
        $now = now();

        DB::table('thread_subscriptions')->upsert(
            [['user_id' => $user->id, 'thread_id' => $thread->id, 'subscribed' => $subscribed, 'created_at' => $now, 'updated_at' => $now]],
            ['user_id', 'thread_id'],
            ['subscribed', 'updated_at'],
        );
    }

    /**
     * After a post: subscribe the member if their setting is on and they
     * have never chosen for this thread. An earlier unsubscribe sticks.
     */
    public function afterPosting(User $user, Thread $thread): void
    {
        if (! $user->subscribe_on_post) {
            return;
        }

        $now = now();

        DB::table('thread_subscriptions')->insertOrIgnore([
            'user_id' => $user->id, 'thread_id' => $thread->id, 'subscribed' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }
}
