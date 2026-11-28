<?php

namespace App\Http\Controllers\Chat;

use App\Chat\ChatPresence;
use App\Chat\ChatPresenter;
use App\Chat\ChatWriter;
use App\Chat\SpeakAs;
use App\Http\Controllers\Controller;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Saying something, editing your own message, reporting someone's, and
 * the moderators' hide, restore and delete.
 */
class ChatMessageController extends Controller
{
    use ResolvesChatAccess;

    public function __construct(private ChatPresenter $presenter) {}

    private function writer(): ChatWriter
    {
        return app(ChatWriter::class);
    }

    public function store(Request $request, SpeakAs $speakAs, ChatPresence $presence, string $slug): JsonResponse
    {
        $user = $request->user();
        $channel = $this->chat()->findBySlug($slug);
        abort_if($channel === null || ! $this->chat()->canView($user, $channel), 404);

        $why = $this->chat()->whyNotPost($user, $channel);
        abort_if($why !== null, 403, $why ?? '');

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.ChatMessage::MAX_LENGTH],
            'as' => ['nullable', 'string', 'max:20'],
        ], ['message.required' => 'Write something first.']);

        $character = $speakAs->resolve($user, $channel, $data['as'] ?? null);
        $message = $this->writer()->say($user, $channel, $data['message'], $character);
        $presence->touch($user, $channel, $character);

        return response()->json(['message' => $this->card($message, $channel)], 201);
    }

    public function update(Request $request, int $message): JsonResponse
    {
        $user = $request->user();
        [$model, $channel] = $this->find($user, $message);

        abort_unless($model->user_id === $user->id && ! $model->isFromBot() && ! $model->isHidden() && $this->chat()->canPost($user, $channel), 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.ChatMessage::MAX_LENGTH],
        ], ['message.required' => 'A message can’t be empty. Ask a moderator to remove it instead.']);

        $this->writer()->edit($model, $data['message']);

        return response()->json(['message' => $this->card($model->refresh(), $channel)]);
    }

    public function hide(Request $request, int $message): JsonResponse
    {
        [$model, $channel] = $this->moderated($request, $message);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        if (! $model->isHidden()) {
            $this->writer()->hide($request->user(), $model, $reason);
        }

        return response()->json(['message' => $this->card($model->refresh(), $channel)]);
    }

    public function restore(Request $request, int $message): JsonResponse
    {
        [$model, $channel] = $this->moderated($request, $message);

        if ($model->isHidden()) {
            $this->writer()->restore($request->user(), $model);
        }

        return response()->json(['message' => $this->card($model->refresh(), $channel)]);
    }

    public function destroy(Request $request, int $message): JsonResponse
    {
        [$model] = $this->moderated($request, $message);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        $this->writer()->delete($request->user(), $model, $reason);

        return response()->json(['deleted' => true]);
    }

    /**
     * Earlier versions of an edited message, for its channel's moderators.
     */
    public function history(Request $request, int $message): JsonResponse
    {
        [$model] = $this->moderated($request, $message);

        return response()->json([
            'versions' => DB::table('chat_message_revisions')->where('chat_message_id', $model->id)->orderByDesc('id')
                ->get(['message', 'created_at'])
                ->map(fn (object $r) => ['text' => $r->message, 'at' => $r->created_at])
                ->all(),
        ]);
    }

    public function report(Request $request, int $message): JsonResponse
    {
        $user = $request->user();
        [$model, $channel] = $this->find($user, $message);

        abort_if($model->isFromBot() || $model->isHidden() || $model->user_id === $user->id, 422, 'You can’t report that message.');

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Say briefly what’s wrong with the message.',
        ]);

        $already = Report::query()->where('reporter_id', $user->id)->where('chat_message_id', $model->id)
            ->where('status', Report::OPEN)->exists();

        if (! $already) {
            Report::create([
                'reporter_id' => $user->id,
                'kind' => 'chat',
                'chat_message_id' => $model->id,
                'chat_channel_id' => $channel->id,
                'reason' => trim($data['reason']),
            ]);
        }

        return response()->json(['ok' => true, 'toast' => 'Thanks: the moderators will take a look.']);
    }

    /**
     * @return array{0: ChatMessage, 1: ChatChannel}
     */
    private function find(?User $user, int $id): array
    {
        $model = ChatMessage::query()->find($id);
        $channel = $model !== null ? $this->chat()->find($model->channel_id) : null;

        abort_if($model === null || $channel === null || ! $this->chat()->canView($user, $channel), 404);

        return [$model, $channel];
    }

    /**
     * @return array{0: ChatMessage, 1: ChatChannel}
     */
    private function moderated(Request $request, int $id): array
    {
        [$model, $channel] = $this->find($request->user(), $id);
        abort_unless($this->chat()->moderatesChannel($request->user(), $channel), 403);

        return [$model, $channel];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(ChatMessage $message, ChatChannel $channel): array
    {
        $user = request()->user();
        ChatPresenter::load(collect([$message]));

        return $this->presenter->cards([$message], $user, $this->chat()->moderatesChannel($user, $channel))[0];
    }
}
