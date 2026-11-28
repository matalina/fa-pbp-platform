<?php

namespace App\Http\Controllers\Messages;

use App\Formatting\Formatter;
use App\Formatting\PostFormatter;
use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Forums\PostingController;
use App\Messages\ConversationWriter;
use App\Messages\MessageAccess;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\Draft;
use App\Models\PrivateMessage;
use App\Models\PrivateMessageRevision;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Replying in a conversation, editing your own messages (any time, with
 * an optional reason) and their earlier versions, which only the
 * conversation's participants can see.
 */
class MessageController extends Controller
{
    public function __construct(private MessageAccess $access, private ConversationWriter $writer) {}

    public function reply(Request $request, ConversationController $conversations, int $conversation): RedirectResponse
    {
        $model = $this->writable($request, $conversation);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.PostingController::MAX_MESSAGE],
            'about' => ['nullable', 'integer'],
        ]);

        $message = $this->writer->reply($request->user(), $model, $data['message'], $this->about($data['about'] ?? null));
        Draft::forget($request->user(), "conversation:{$model->id}");

        return redirect($conversations->pageUrl($model, $message));
    }

    public function update(Request $request, ConversationController $conversations, int $message): RedirectResponse
    {
        $model = PrivateMessage::query()->written()->findOrFail($message);
        $conversation = $this->writable($request, $model->conversation_id);
        abort_unless($model->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.PostingController::MAX_MESSAGE],
            'reason' => ['nullable', 'string', 'max:500'],
            'about' => ['nullable', 'integer'],
        ]);

        $reason = isset($data['reason']) && trim($data['reason']) !== '' ? trim($data['reason']) : null;
        $this->writer->edit($request->user(), $model, $data['message'], $reason, $this->about($data['about'] ?? null), $request->has('about'));
        Draft::forget($request->user(), "message:{$model->id}");

        return redirect($conversations->pageUrl($conversation, $model));
    }

    /**
     * Earlier versions of a message, for the conversation's participants.
     */
    public function history(Request $request, PostFormatter $formatter, ConversationController $conversations, int $message): Response
    {
        $model = PrivateMessage::query()->written()->with(['user', 'editor'])->findOrFail($message);
        $conversation = $conversations->find($request, $model->conversation_id);

        $revisions = PrivateMessageRevision::query()->with('editor')
            ->where('private_message_id', $model->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get();

        $render = fn (string $text, string $format) => $formatter->finish(
            [0 => app(Formatter::class)->render($formatter->parse($text, $format))],
            [0 => null],
            [0 => Identity::accountName($model->user)],
        )[0];

        return Inertia::render('messages/History', [
            'conversation' => ['id' => $conversation->id, 'subject' => $conversation->subject, 'url' => $conversation->url()],
            'message' => [
                'url' => $model->url(),
                'by' => Identity::accountName($model->user),
                'html' => $render($model->message, $model->format),
                'editedAt' => $model->edited_at?->toIso8601String(),
                'reason' => $model->edit_reason,
            ],
            'revisions' => $revisions->map(fn (PrivateMessageRevision $r) => [
                'id' => $r->id,
                'replacedAt' => $r->created_at?->toIso8601String(),
                'reason' => $r->reason,
                'html' => $render($r->message, $r->format),
            ])->values()->all(),
        ]);
    }

    private function writable(Request $request, int $conversation): Conversation
    {
        $model = Conversation::query()->find($conversation);

        abort_if($model === null || ! $this->access->isMember($request->user(), $model), 404);
        abort_unless($this->access->canSend($request->user()), 403);

        return $model;
    }

    private function about(?int $id): ?Character
    {
        if ($id === null) {
            return null;
        }

        $character = Character::query()->publicProfiles()->find($id);
        abort_if($character === null, 422, 'That character wasn’t found.');

        return $character;
    }
}
