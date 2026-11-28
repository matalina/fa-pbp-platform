<?php

namespace App\Http\Controllers\Chat;

use App\Chat\ChatPresence;
use App\Events\ChatActivity;
use App\Http\Controllers\Controller;
use App\Models\ChatRestriction;
use App\Models\User;
use App\Moderation\ModerationLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A channel's moderators mute someone there for a set time (they can
 * read but not speak) or remove them (they can't open the channel), for
 * a set time or until lifted. Moderators of the channel can't be shut
 * out of it. Every action is logged.
 */
class ChatRestrictionController extends Controller
{
    /** Lengths offered, in minutes. */
    public const LENGTHS = [15, 60, 1440, 10080];

    use ResolvesChatAccess;

    public function __construct(private ModerationLog $log) {}

    public function store(Request $request, ChatPresence $presence, string $slug): JsonResponse
    {
        $by = $request->user();
        $channel = $this->chat()->findBySlug($slug);
        abort_if($channel === null || ! $this->chat()->moderatesChannel($by, $channel), 404);

        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in([ChatRestriction::MUTE, ChatRestriction::REMOVE])],
            // Mutes are always for a set time; a removal can last until lifted.
            'minutes' => ['nullable', 'integer', Rule::in(self::LENGTHS), Rule::requiredIf($request->input('kind') === ChatRestriction::MUTE)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $target = User::query()->whereNull('deleted_member_at')->whereKey((int) $data['user_id'])->first();
        abort_if($target === null, 404);
        abort_if($target->id === $by->id || $this->chat()->moderatesChannel($target, $channel), 422, 'Moderators of this channel can’t be muted or removed here.');

        $restriction = ChatRestriction::create([
            'channel_id' => $channel->id,
            'user_id' => $target->id,
            'kind' => $data['kind'],
            'until' => isset($data['minutes']) ? now()->addMinutes((int) $data['minutes']) : null,
            'by_user_id' => $by->id,
            'reason' => isset($data['reason']) ? trim($data['reason']) : null,
        ]);

        $entry = $this->log->record($by, 'chat.'.$data['kind'], null, $data['reason'] ?? null, [
            'channel' => $channel->name,
            'until' => $restriction->until?->toIso8601String(),
        ], $target->id);
        $entry->forceFill(['chat_channel_id' => $channel->id])->save();

        if ($data['kind'] === ChatRestriction::REMOVE) {
            $presence->leave($target, $channel);
        }

        // Their page hears it and reloads (the removed one is shut out).
        ChatActivity::dispatch($channel->id, ChatActivity::ROSTER);

        return response()->json(['ok' => true, 'toast' => $data['kind'] === ChatRestriction::MUTE
            ? "{$target->name} is muted here."
            : "{$target->name} is removed from this channel."]);
    }

    public function lift(Request $request, ChatRestriction $restriction): JsonResponse
    {
        $by = $request->user();
        $channel = $this->chat()->find($restriction->channel_id);
        abort_if($channel === null || ! $this->chat()->moderatesChannel($by, $channel), 404);

        if ($restriction->lifted_at === null) {
            $restriction->forceFill(['lifted_at' => now()])->save();
            $entry = $this->log->record($by, 'chat.lift', null, null, [
                'channel' => $channel->name,
                'kind' => $restriction->kind,
            ], $restriction->user_id);
            $entry->forceFill(['chat_channel_id' => $channel->id])->save();
            ChatActivity::dispatch($channel->id, ChatActivity::ROSTER);
        }

        return response()->json(['ok' => true]);
    }
}
