<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A new reply, for people reading the thread right now. The channel is
 * authorised by App\Broadcasting\ThreadChannel; the payload holds only the
 * post id and the name it was posted as (never the text, so NSFW posts
 * stay hidden until the page applies its own rules).
 */
class ReplyPosted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public int $threadId, public int $postId, public string $by) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("forums.thread.{$this->threadId}");
    }

    public function broadcastAs(): string
    {
        return 'reply.posted';
    }

    /**
     * @return array{postId: int, by: string}
     */
    public function broadcastWith(): array
    {
        return ['postId' => $this->postId, 'by' => $this->by];
    }
}
