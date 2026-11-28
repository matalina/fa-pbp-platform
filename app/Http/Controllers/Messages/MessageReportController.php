<?php

namespace App\Http\Controllers\Messages;

use App\Http\Controllers\Controller;
use App\Messages\MessageAccess;
use App\Models\Conversation;
use App\Models\PrivateMessage;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A participant reports a private message. The report goes to the
 * moderators who handle messages (Staff and site-wide forum moderators),
 * and from then on they can read that conversation, and only that one.
 */
class MessageReportController extends Controller
{
    public function store(Request $request, MessageAccess $access, int $message): RedirectResponse
    {
        $model = PrivateMessage::query()->written()->findOrFail($message);
        $conversation = Conversation::query()->findOrFail($model->conversation_id);
        $user = $request->user();

        abort_unless($access->isMember($user, $conversation), 404);

        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Say briefly what’s wrong with the message.',
        ]);

        $already = Report::query()->where('reporter_id', $user->id)
            ->where('private_message_id', $model->id)->where('status', Report::OPEN)->exists();

        if (! $already) {
            Report::create([
                'reporter_id' => $user->id,
                'kind' => 'message',
                'private_message_id' => $model->id,
                'conversation_id' => $conversation->id,
                'reason' => trim($data['reason']),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thanks: the moderators will take a look at this conversation.']);

        return back();
    }
}
