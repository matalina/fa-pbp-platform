<?php

namespace App\Chat;

use App\Models\ChatChannel;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * How far each member has read in each channel, for the unread counts in
 * the channel list. Someone who never opened a channel counts only the
 * last day's messages as new.
 */
class ChatReads
{
    public function markRead(User $user, ChatChannel $channel, int $messageId): void
    {
        $current = DB::table('chat_reads')->where('channel_id', $channel->id)->where('user_id', $user->id)->value('last_read_id');

        if ($current === null) {
            DB::table('chat_reads')->insert(['channel_id' => $channel->id, 'user_id' => $user->id, 'last_read_id' => $messageId]);
        } elseif ($messageId > (int) $current) {
            DB::table('chat_reads')->where('channel_id', $channel->id)->where('user_id', $user->id)->update(['last_read_id' => $messageId]);
        }
    }

    /**
     * New messages from others per channel.
     *
     * @param  array<int, int>  $channelIds
     * @return array<int, int> channel id => count
     */
    public function unread(User $user, array $channelIds): array
    {
        if ($channelIds === []) {
            return [];
        }

        $read = DB::table('chat_reads')->where('user_id', $user->id)->whereIn('channel_id', $channelIds)
            ->pluck('last_read_id', 'channel_id');
        $out = [];

        foreach ($channelIds as $id) {
            $query = DB::table('chat_messages')->where('channel_id', $id)->whereNull('hidden_at')
                ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $user->id));

            if ($read->has($id)) {
                $query->where('id', '>', (int) $read[$id]);
            } else {
                $query->where('created_at', '>', now()->subDay());
            }

            $out[$id] = $query->count();
        }

        return $out;
    }
}
