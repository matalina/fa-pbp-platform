<?php

namespace App\Http\Controllers\Staff;

use App\Characters\CharacterClaim;
use App\Forums\Identity;
use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\ClaimRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Members who lost an old account's password ask staff to move the
 * character. Staff check, then move it (with its old login, when nobody
 * uses that login and it holds only this character) or decline.
 */
class ClaimRequestController extends Controller
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function pending(CharacterClaim $claims): array
    {
        return array_values(ClaimRequest::query()->with('user')->where('status', ClaimRequest::PENDING)->oldest()->get()
            ->map(function (ClaimRequest $request) use ($claims) {
                $found = $claims->find($request->character_name);

                return [
                    'id' => $request->id,
                    'member' => ['name' => Identity::accountName($request->user), 'url' => $request->user?->profileUrl()],
                    'characterName' => $request->character_name,
                    'note' => $request->note,
                    'at' => $request->created_at?->toIso8601String(),
                    'found' => $found ? [
                        'id' => $found->id,
                        'name' => $found->name,
                        'url' => $found->url(),
                        'owner' => $found->owner ? Identity::accountName($found->owner) : null,
                        'wholeLogin' => $request->user !== null && $claims->refusal($found, $request->user) === null,
                    ] : null,
                ];
            })->all());
    }

    public function move(Request $request, CharacterClaim $claims, ClaimRequest $claim): RedirectResponse
    {
        abort_unless($claim->status === ClaimRequest::PENDING && $claim->user !== null, 409);

        $data = $request->validate(['character_id' => ['required', 'integer', 'exists:characters,id']]);
        $character = Character::query()->whereKey($data['character_id'])->firstOrFail();
        $member = $claim->user;

        abort_if($character->is_shared || $character->user_id === $member->id, 422, 'That character can’t be moved to this member.');

        $claims->refusal($character, $member) === null
            ? $claims->takeOverLogin($character, $member, $request->user())
            : $claims->moveCharacter($character, $member, $request->user());

        $claim->forceFill([
            'status' => ClaimRequest::DONE,
            'character_id' => $character->id,
            'handled_by' => $request->user()->id,
            'handled_at' => now(),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Moved {$character->name} to {$member->name}."]);

        return back();
    }

    public function decline(Request $request, ClaimRequest $claim): RedirectResponse
    {
        abort_unless($claim->status === ClaimRequest::PENDING, 409);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $claim->forceFill([
            'status' => ClaimRequest::DECLINED,
            'handled_by' => $request->user()->id,
            'handled_note' => $data['note'] ?? null,
            'handled_at' => now(),
        ])->save();

        return back();
    }
}
