<?php

namespace App\Listeners;

use App\Chat\ChatAnnouncer;
use App\Events\PostPublished;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * FAbot announces new threads and replies in the default chat channel
 * (on the queue).
 */
class AnnouncePostInChat implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private ChatAnnouncer $announcer) {}

    public function handle(PostPublished $event): void
    {
        $this->announcer->post($event->postId, $event->startsThread);
    }
}
