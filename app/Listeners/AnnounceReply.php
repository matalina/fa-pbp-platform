<?php

namespace App\Listeners;

use App\Events\PostPublished;
use App\Events\ReplyPosted;
use App\Forums\Identity;
use App\Models\Post;

/**
 * Tells readers of a thread that a reply arrived (live alert).
 */
class AnnounceReply
{
    public function handle(PostPublished $event): void
    {
        if ($event->startsThread) {
            return;
        }

        $post = Post::query()->with(['user', 'character'])->find($event->postId);

        if ($post === null || (int) $post->getAttribute('visible') !== Post::VISIBLE) {
            return;
        }

        ReplyPosted::dispatch($post->thread_id, $post->id, Identity::name($post->user, $post->character, $post->author_name));
    }
}
