<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new thread or reply was posted (fired once the post is saved).
 * Listeners: notifications, live alerts, Discord.
 */
class PostPublished
{
    use Dispatchable;

    public function __construct(public int $postId, public bool $startsThread) {}
}
