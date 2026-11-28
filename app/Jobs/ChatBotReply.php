<?php

namespace App\Jobs;

use App\Chat\ChatAccess;
use App\Chat\ChatBot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * FAbot answers someone who said its name, a moment later.
 */
class ChatBotReply implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $channelId, public string $toName, public bool $greeting = false) {}

    public function handle(ChatAccess $access, ChatBot $bot): void
    {
        $channel = $access->find($this->channelId);

        if ($channel !== null) {
            $bot->reply($channel, $this->toName, $this->greeting);
        }
    }
}
