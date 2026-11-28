<?php

namespace App\Characters;

use App\Discord\DiscordAnnouncer;
use App\Enums\CharacterStatus;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\User;
use App\Notifications\StaffNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A character's way through approval: draft → pending → approved or
 * rejected, and the retire toggle. Every step is kept on the character.
 */
class CharacterWorkflow
{
    /**
     * Sends a draft (or a rejected character) to the staff queue, or
     * approves it straight away when the owner has the bypass flag.
     */
    public function submit(Character $character, User $by, ?string $note = null): void
    {
        if (! in_array($character->status, [CharacterStatus::Draft, CharacterStatus::Rejected], true)) {
            throw ValidationException::withMessages(['status' => 'Only a draft or a rejected character can be submitted.']);
        }

        if (! $by->isApproved()) {
            throw ValidationException::withMessages(['status' => 'Your account needs staff approval before you can submit a character.']);
        }

        DB::transaction(function () use ($character, $by, $note) {
            $character->forceFill(['status' => CharacterStatus::Pending, 'submitted_at' => now()])->save();
            $this->record($character, $by, CharacterEvent::SUBMITTED, $note);

            if ($character->owner?->bypass_approval) {
                $this->approve($character, $by, 'Approved automatically: the account skips the queue.');
            }
        });
    }

    public function approve(Character $character, User $by, ?string $note = null): void
    {
        $this->expect($character, CharacterStatus::Pending);

        $character->forceFill(['status' => CharacterStatus::Approved, 'approved_at' => now()])->save();
        $this->record($character, $by, CharacterEvent::APPROVED, $note);
        app(StaffNotifications::class)->characterDecided($character, $by, true, $note);
        // Discord channels that asked for newly approved characters.
        app(DiscordAnnouncer::class)->characterApproved($character);
    }

    public function reject(Character $character, User $by, string $note): void
    {
        $this->expect($character, CharacterStatus::Pending);

        $character->forceFill(['status' => CharacterStatus::Rejected])->save();
        $this->record($character, $by, CharacterEvent::REJECTED, $note);
        app(StaffNotifications::class)->characterDecided($character, $by, false, $note);
    }

    /**
     * Retiring is a toggle: a retired character keeps its posts and page
     * but leaves the post-as menus, and comes back without approval.
     */
    public function toggleRetired(Character $character, User $by): void
    {
        if ($character->status === CharacterStatus::Approved) {
            $character->forceFill(['status' => CharacterStatus::Retired])->save();
            $this->record($character, $by, CharacterEvent::RETIRED);

            return;
        }

        $this->expect($character, CharacterStatus::Retired);
        $character->forceFill(['status' => CharacterStatus::Approved])->save();
        $this->record($character, $by, CharacterEvent::REACTIVATED);
    }

    private function expect(Character $character, CharacterStatus $status): void
    {
        if ($character->status !== $status) {
            throw ValidationException::withMessages(['status' => "This character is {$character->status->value}, not {$status->value}."]);
        }
    }

    private function record(Character $character, User $by, string $action, ?string $note = null): void
    {
        $note = $note !== null ? trim($note) : null;

        $character->events()->create([
            'user_id' => $by->id,
            'action' => $action,
            'note' => $note === '' ? null : $note,
        ]);
    }
}
