<?php

namespace App\Chat;

use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\ModerationEntry;
use App\Models\User;
use App\Support\SiteSettings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Chat history is kept forever unless an admin trims it: by hand (one
 * channel or all, everything before a date) or on a schedule ("keep the
 * last 12 months", off by default, run nightly). Every run is logged.
 */
class ChatTrimmer
{
    public const MONTHS_SETTING = 'chat_keep_months';

    public function __construct(private SiteSettings $settings) {}

    /**
     * @return Builder<ChatMessage>
     */
    public function query(?ChatChannel $channel, CarbonInterface $before): Builder
    {
        return ChatMessage::query()
            ->when($channel !== null, fn (Builder $query) => $query->where('channel_id', $channel?->id))
            ->where('created_at', '<', $before);
    }

    public function count(?ChatChannel $channel, CarbonInterface $before): int
    {
        return $this->query($channel, $before)->count();
    }

    public function trim(?ChatChannel $channel, CarbonInterface $before, ?User $by): int
    {
        $deleted = 0;

        // In batches, so a large trim doesn't hold one long lock.
        do {
            $ids = $this->query($channel, $before)->orderBy('id')->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : ChatMessage::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        DB::table('chat_presences')->where('last_seen_at', '<', now()->subDay())->delete();

        ModerationEntry::create([
            'user_id' => $by?->id,
            'action' => 'chat.trim',
            'chat_channel_id' => $channel?->id,
            'details' => [
                'channel' => $channel->name ?? 'All channels',
                'before' => $before->toIso8601String(),
                'deleted' => $deleted,
                'scheduled' => $by === null,
            ],
        ]);

        return $deleted;
    }

    /**
     * Months of history to keep, or null when the scheduled trim is off.
     */
    public function keepMonths(): ?int
    {
        $months = (int) $this->settings->get(self::MONTHS_SETTING, 0);

        return $months > 0 ? $months : null;
    }

    /**
     * The nightly run: nothing unless an admin turned it on.
     */
    public function scheduled(): ?int
    {
        $months = $this->keepMonths();

        return $months === null ? null : $this->trim(null, now()->subMonths($months), null);
    }
}
