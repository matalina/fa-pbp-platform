<?php

namespace App\Jobs;

use App\Http\Middleware\PreviewMode;
use App\Models\DiscordChannel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Sends one message to one Discord channel's webhook, on the queue.
 * Discord's rate limits (429) are waited out; other failures are retried
 * a few times and the last error is shown to staff on the Discord page.
 * The webhook address is read from the database when sending, so it never
 * sits in the queue.
 */
class SendDiscordMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(public int $channelId, public array $payload)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 120, 600];
    }

    public function handle(): void
    {
        $channel = DiscordChannel::query()->find($this->channelId);

        // A preview never posts to the real Discord.
        if ($channel === null || ! $channel->is_active || PreviewMode::on()) {
            return;
        }

        try {
            $response = Http::timeout(10)->acceptJson()->post($channel->webhook_url, $this->payload);
        } catch (ConnectionException) {
            // The exception's message holds the address: keep it out of the logs.
            throw new RuntimeException("Could not reach Discord for channel {$channel->id}.");
        }

        if ($response->status() === 429) {
            $this->release((int) ceil((float) ($response->json('retry_after') ?? 5)));

            return;
        }

        if ($response->failed()) {
            // Never store or log the address itself: only Discord's message.
            $error = Str::limit("Discord said {$response->status()}: ".(string) ($response->json('message') ?? ''), 250);
            $channel->forceFill(['last_error' => $error])->save();

            throw new RuntimeException("Channel {$channel->id}: {$error}");
        }

        $channel->forceFill(['last_sent_at' => now(), 'last_error' => null])->save();
    }

    public function failed(?Throwable $exception): void
    {
        DiscordChannel::query()->whereKey($this->channelId)->whereNull('last_error')
            ->update(['last_error' => 'Could not reach Discord.']);
    }
}
