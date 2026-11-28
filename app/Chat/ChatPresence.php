<?php

namespace App\Chat;

use App\Events\ChatActivity;
use App\Models\Character;
use App\Models\ChatChannel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who has a channel open right now, as the account or character they
 * are speaking as. The page checks in every few seconds and says when
 * it closes; someone who stops checking in drops off after a minute.
 *
 * Members who hide from Who's online (Settings → Forums) are left out
 * of the list for everyone but staff and themselves; others see only
 * "And N hidden members".
 */
class ChatPresence
{
    /** Seconds without a check-in before someone counts as gone. */
    public const STALE_AFTER = 60;

    public function __construct(private ChatPresenter $presenter) {}

    /**
     * A check-in. Returns true when the member just arrived (they weren't
     * here a minute ago), so FAbot can greet them.
     */
    public function touch(User $user, ChatChannel $channel, ?Character $character): bool
    {
        $row = DB::table('chat_presences')->where('channel_id', $channel->id)->where('user_id', $user->id)->first();
        $now = now();
        $arrived = $row === null || Carbon::parse($row->last_seen_at)->lt($now->copy()->subSeconds(self::STALE_AFTER));
        $changed = $arrived || (int) ($row->character_id ?? 0) !== (int) ($character->id ?? 0);

        if ($row === null) {
            DB::table('chat_presences')->insert([
                'channel_id' => $channel->id, 'user_id' => $user->id, 'character_id' => $character?->id,
                'joined_at' => $now, 'last_seen_at' => $now,
            ]);
        } else {
            DB::table('chat_presences')->where('channel_id', $channel->id)->where('user_id', $user->id)->update([
                'character_id' => $character?->id,
                'last_seen_at' => $now,
                ...($arrived ? ['joined_at' => $now] : []),
            ]);
        }

        if ($changed) {
            ChatActivity::dispatch($channel->id, ChatActivity::ROSTER);
        }

        return $arrived;
    }

    public function leave(User $user, ChatChannel $channel): void
    {
        $gone = DB::table('chat_presences')->where('channel_id', $channel->id)->where('user_id', $user->id)->delete();

        if ($gone > 0) {
            ChatActivity::dispatch($channel->id, ChatActivity::ROSTER);
        }
    }

    /**
     * The people list for one viewer.
     *
     * @return array{people: array<int, array<string, mixed>>, hidden: int}
     */
    public function roster(User $viewer, ChatChannel $channel, bool $moderator): array
    {
        $rows = DB::table('chat_presences')->where('channel_id', $channel->id)
            ->where('last_seen_at', '>=', now()->subSeconds(self::STALE_AFTER))
            ->get();

        $users = User::query()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');
        $characters = Character::query()->with('owner')->whereIn('id', $rows->pluck('character_id')->filter())->get()->keyBy('id');
        $seesHidden = $viewer->isStaff();
        $people = [];
        $hidden = 0;

        foreach ($rows as $row) {
            $user = $users->get($row->user_id);

            if ($user === null || $user->isDeletedMember()) {
                continue;
            }

            $isHidden = (bool) $user->hide_online;

            if ($isHidden && ! $seesHidden && $user->id !== $viewer->id) {
                $hidden++;

                continue;
            }

            $character = $row->character_id ? $characters->get($row->character_id) : null;
            $people[] = [
                'userId' => $user->id,
                'who' => $this->presenter->speaker($user, $character),
                'account' => $user->name,
                'hidden' => $isHidden,
                'me' => $user->id === $viewer->id,
                // Moderators act on the account behind a character.
                'canModerate' => $moderator && $user->id !== $viewer->id,
            ];
        }

        usort($people, fn (array $a, array $b) => strnatcasecmp($a['who']['name'], $b['who']['name']));

        return ['people' => $people, 'hidden' => $hidden];
    }

    public function prune(): int
    {
        return DB::table('chat_presences')->where('last_seen_at', '<', now()->subSeconds(self::STALE_AFTER * 5))->delete();
    }
}
