<?php

namespace App\Listeners;

use App\Events\PostPublished;
use App\Notifications\PostNotifications;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Notifies subscribers, mentioned members and quoted authors of a new
 * post, on the queue so posting stays quick.
 */
class NotifyAboutPost implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private PostNotifications $notifications) {}

    public function handle(PostPublished $event): void
    {
        $this->notifications->published($event->postId);
    }
}
