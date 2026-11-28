<?php

namespace App\Http\Controllers\Messages;

use App\Enums\ApprovalStatus;
use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Messages\ConversationWriter;
use App\Messages\MessageAccess;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Your own place in a conversation: adding people (any participant may),
 * leaving, muting and archiving, and finding members to message.
 */
class ParticipantController extends Controller
{
    public function __construct(private MessageAccess $access, private ConversationWriter $writer) {}

    public function add(Request $request, int $conversation): RedirectResponse
    {
        $model = $this->mine($request, $conversation);
        abort_unless($this->access->canSend($request->user()), 403);

        $data = $request->validate([
            'users' => ['required', 'array', 'min:1', 'max:'.MessageAccess::MAX_PARTICIPANTS],
            'users.*' => ['integer'],
        ]);

        $users = User::query()->whereIn('id', $data['users'])->get();
        $this->writer->addParticipants($request->user(), $model, $users);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to the conversation.']);

        return back();
    }

    public function leave(Request $request, int $conversation): RedirectResponse
    {
        $this->writer->leave($request->user(), $this->mine($request, $conversation));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'You left the conversation.']);

        return redirect('/messages');
    }

    public function mute(Request $request, int $conversation): RedirectResponse
    {
        $data = $request->validate(['muted' => ['required', 'boolean']]);
        $this->writer->setMuted($request->user(), $this->mine($request, $conversation), (bool) $data['muted']);

        return back();
    }

    public function archive(Request $request, int $conversation): RedirectResponse
    {
        $data = $request->validate(['archived' => ['required', 'boolean']]);
        $this->writer->setArchived($request->user(), $this->mine($request, $conversation), (bool) $data['archived']);

        return back();
    }

    /**
     * Members to message, by account name, or by a character's name (which
     * finds the account that plays it; members can see who plays whom).
     */
    public function recipients(Request $request): JsonResponse
    {
        $typed = mb_strtolower(trim((string) $request->query('q', '')));

        if (mb_strlen($typed) < 1) {
            return response()->json([]);
        }

        $me = $request->user();
        $accounts = $this->receivable()
            ->where(fn (Builder $q) => $q->where('name_key', 'like', "{$typed}%")->orWhere('name_key', 'like', "% {$typed}%"))
            ->where('id', '!=', $me->id)
            ->orderBy('name')->limit(8)->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'detail' => 'Account']);

        $characters = Character::query()->publicProfiles()->whereNotNull('user_id')
            ->where(fn (Builder $q) => $q->where('name_key', 'like', "{$typed}%")->orWhere('name_key', 'like', "% {$typed}%")
                ->orWhere('alias_key', 'like', "{$typed}%"))
            ->whereIn('user_id', $this->receivable()->select('id'))
            ->where('user_id', '!=', $me->id)
            ->with('owner')->orderBy('name')->limit(8)->get()
            ->map(fn (Character $c) => ['id' => (int) $c->user_id, 'name' => Identity::accountName($c->owner), 'detail' => "Plays {$c->name}"]);

        return response()->json($accounts->concat($characters)->unique('id')->take(10)->values()->all());
    }

    /**
     * @return Builder<User>
     */
    private function receivable(): Builder
    {
        return User::query()->where('approval_status', ApprovalStatus::Approved)
            ->whereNull('deleted_member_at')->whereNull('merged_into_id');
    }

    private function mine(Request $request, int $conversation): Conversation
    {
        $model = Conversation::query()->find($conversation);
        abort_if($model === null || ! $this->access->isMember($request->user(), $model), 404);

        return $model;
    }
}
