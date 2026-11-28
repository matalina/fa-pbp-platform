<?php

namespace App\Http\Controllers\Staff;

use App\Characters\CharacterPresenter;
use App\Characters\CharacterWorkflow;
use App\Enums\CharacterStatus;
use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\User;
use App\Moderation\ModerationLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The character half of the staff queue: read the profile, then approve
 * or reject it with notes the player can see.
 */
class CharacterApprovalController extends Controller
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function pending(CharacterPresenter $presenter, User $viewer): array
    {
        return array_values(Character::query()
            ->with(['owner', 'events.user'])
            ->where('status', CharacterStatus::Pending)
            ->orderBy('submitted_at')
            ->get()
            ->map(fn (Character $character) => [
                'profile' => $presenter->profile($character, $viewer),
                'owner' => $character->owner ? [
                    'name' => Identity::accountName($character->owner),
                    'url' => $character->owner->profileUrl(),
                ] : null,
                'submittedAt' => $character->submitted_at?->toIso8601String(),
                'submitNote' => $character->events->firstWhere('action', CharacterEvent::SUBMITTED)?->note,
                'earlier' => $character->events
                    ->whereIn('action', [CharacterEvent::APPROVED, CharacterEvent::REJECTED])
                    ->map(fn (CharacterEvent $e) => [
                        'action' => $e->action,
                        'note' => $e->note,
                        'by' => $e->user ? Identity::accountName($e->user) : null,
                        'at' => $e->created_at?->toIso8601String(),
                    ])->values()->all(),
            ])->all());
    }

    public function approve(Request $request, CharacterWorkflow $workflow, Character $character): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        $workflow->approve($character, $request->user(), $data['note'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Approved {$character->name}."]);

        return back();
    }

    public function reject(Request $request, CharacterWorkflow $workflow, Character $character): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']], [
            'note.required' => 'Tell the player what to change: the note is shown to them.',
        ]);
        $workflow->reject($character, $request->user(), $data['note']);

        Inertia::flash('toast', ['type' => 'info', 'message' => "Sent {$character->name} back with your notes."]);

        return back();
    }

    /**
     * The bypass flag: this account's characters skip the queue.
     */
    public function bypass(Request $request, User $user, ModerationLog $log): RedirectResponse
    {
        $data = $request->validate(['bypass' => ['required', 'boolean']]);
        $user->forceFill(['bypass_approval' => $data['bypass']])->save();
        $log->record($request->user(), $data['bypass'] ? 'bypass.on' : 'bypass.off', null, null, [], $user->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => $data['bypass']
            ? "{$user->name}'s new characters are approved straight away."
            : "{$user->name}'s new characters go through the queue."]);

        return back();
    }
}
