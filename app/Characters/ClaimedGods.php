<?php

namespace App\Characters;

use App\Enums\CharacterStatus;
use App\Models\CharacterGod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reborn gods claimed by characters. A god counts as claimed once its
 * character is submitted (pending), approved or retired; drafts don't
 * hold a claim.
 */
class ClaimedGods
{
    public const CLAIMING = [CharacterStatus::Pending, CharacterStatus::Approved, CharacterStatus::Retired];

    /**
     * For the profile form's warning: every claim except this character's own.
     *
     * @return list<array{key: string, label: string, character: string}>
     */
    public function claimsExcept(?int $characterId): array
    {
        return array_values($this->claims(self::CLAIMING)
            ->when($characterId !== null, fn (Collection $gods) => $gods->where('character_id', '!=', $characterId))
            ->map(fn (CharacterGod $god) => [
                'key' => $god->god_key,
                'label' => $god->label(),
                'character' => (string) $god->character?->name,
            ])->all());
    }

    /**
     * The Claimed gods page: approved and retired characters' gods, by pantheon.
     *
     * @return Collection<int, CharacterGod>
     */
    public function published(): Collection
    {
        return $this->claims([CharacterStatus::Approved, CharacterStatus::Retired]);
    }

    /**
     * @param  list<CharacterStatus>  $statuses
     * @return Collection<int, CharacterGod>
     */
    private function claims(array $statuses): Collection
    {
        return CharacterGod::query()
            ->with('character.owner')
            ->whereHas('character', fn (Builder $q) => $q->whereIn('status', $statuses)->where('is_reborn', true))
            ->orderBy('pantheon')->orderBy('god')
            ->get();
    }
}
