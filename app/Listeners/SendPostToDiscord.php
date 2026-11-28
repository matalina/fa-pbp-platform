<?php

namespace App\Listeners;

use App\Discord\DiscordAnnouncer;
use App\Events\PostPublished;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * New threads and replies in public forums go to the Discord channels
 * staff chose for them (on the queue).
 */
class SendPostToDiscord implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private DiscordAnnouncer $discord) {}

    public function handle(PostPublished $event): void
    {
        $this->discord->post($event->postId, $event->startsThread);
    }
}
