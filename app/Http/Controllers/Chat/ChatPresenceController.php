<?php

namespace App\Http\Controllers\Chat;

use App\Chat\ChatBot;
use App\Chat\ChatPresence;
use App\Chat\SpeakAs;
use App\Http\Controllers\Controller;
use App\Models\ChatChannel;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The page checks in while a channel is open (and says when it closes),
 * so the people list stays live. Arriving is when FAbot says hello.
 */
class ChatPresenceController extends Controller
{
    use ResolvesChatAccess;

    public function __construct(private ChatPresence $presence) {}

    public function touch(Request $request, SpeakAs $speakAs, ChatBot $bot, string $slug): JsonResponse
    {
        $user = $request->user();
        $channel = $this->channel($user, $slug);
        $character = null;

        if ($this->chat()->canPost($user, $channel)) {
            try {
                $character = $speakAs->resolve($user, $channel, $request->string('as')->toString());
            } catch (ValidationException) {
                // Not someone they can be here (yet): shown as the account.
            }
        }

        if ($this->presence->touch($user, $channel, $character) && $request->boolean('arrived')) {
            $bot->welcome($channel, $user, $character->name ?? $user->name);
        }

        return response()->json(['ok' => true]);
    }

    public function leave(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $channel = $this->chat()->findBySlug($slug);

        if ($channel !== null) {
            $this->presence->leave($user, $channel);
        }

        return response()->json(['ok' => true]);
    }

    public function roster(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $channel = $this->channel($user, $slug);

        $moderator = $this->chat()->moderatesChannel($user, $channel);

        return response()->json([
            ...$this->presence->roster($user, $channel, $moderator),
            // A mute starts or ends without a reload.
            'cannotPost' => $this->chat()->whyNotPost($user, $channel),
        ]);
    }

    private function channel(User $user, string $slug): ChatChannel
    {
        $channel = $this->chat()->findBySlug($slug);
        abort_if($channel === null || ! $this->chat()->canView($user, $channel), 404);

        return $channel;
    }
}
