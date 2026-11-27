<?php

namespace App\Policies;

use App\Enums\CharacterStatus;
use App\Enums\Permission;
use App\Models\Character;
use App\Models\User;

/**
 * Approved and retired profiles are public. Drafts, pending and rejected
 * ones are seen only by their owner and by staff who approve characters.
 * Shared characters belong to no login, so staff manage them.
 */
class CharacterPolicy
{
    public function view(?User $user, Character $character): bool
    {
        return $character->isPublic() || $this->owns($user, $character) || $this->reviews($user);
    }

    public function create(User $user): bool
    {
        return ! $user->isDeletedMember();
    }

    public function update(User $user, Character $character): bool
    {
        return $this->owns($user, $character) || $this->reviews($user);
    }

    public function submit(User $user, Character $character): bool
    {
        return $this->owns($user, $character)
            && in_array($character->status, [CharacterStatus::Draft, CharacterStatus::Rejected], true);
    }

    public function retire(User $user, Character $character): bool
    {
        return ($this->owns($user, $character) || $this->reviews($user))
            && in_array($character->status, [CharacterStatus::Approved, CharacterStatus::Retired], true);
    }

    /**
     * Drafts that were never submitted can be thrown away by their owner.
     */
    public function delete(User $user, Character $character): bool
    {
        return $this->owns($user, $character) && $character->status === CharacterStatus::Draft;
    }

    public function review(User $user): bool
    {
        return $this->reviews($user);
    }

    private function owns(?User $user, Character $character): bool
    {
        return $user !== null && ! $user->isDeletedMember() && $character->user_id === $user->id;
    }

    private function reviews(?User $user): bool
    {
        return $user !== null && $user->hasPermission(Permission::ApproveCharacters);
    }
}
