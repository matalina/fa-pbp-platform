<?php

namespace App\Listeners;

use App\Events\PostEdited;
use App\Models\Post;
use App\Notifications\PostNotifications;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * After an edit, people newly @mentioned are told (on the queue).
 */
class NotifyNewMentions implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private PostNotifications $notifications) {}

    public function handle(PostEdited $event): void
    {
        $post = Post::query()->with('thread')->find($event->postId);

        if ($post !== null) {
            $this->notifications->edited($post, $event->mentionsBefore);
        }
    }
}
