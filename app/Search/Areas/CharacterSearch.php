<?php

namespace App\Search\Areas;

use App\Forums\Identity;
use App\Models\Character;
use App\Models\User;
use App\Search\Excerpt;
use App\Search\SearchArea;
use App\Search\SearchQuery;
use App\Search\SearchResult;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Character profiles: approved and retired characters (drafts, pending
 * and rejected ones never), by name, also-known-as name and profile
 * text. Owner-only secrets are never searched. Who plays a character is
 * shown to signed-in members only, as on the profile itself. Bio pages
 * join this area in the wiki phase.
 */
class CharacterSearch implements SearchArea
{
    /** The columns of the characters_search full-text index, in order. */
    public const COLUMNS = ['name', 'alias_name', 'occupation', 'origin', 'physical_description', 'psychological_description', 'powers', 'talents_other'];

    public function key(): string
    {
        return 'characters';
    }

    public function label(): string
    {
        return 'Characters';
    }

    public function availableTo(?User $viewer): bool
    {
        return true;
    }

    public function search(SearchQuery $query, ?User $viewer, int $perPage, int $page): LengthAwarePaginator
    {
        $characters = Character::query()->publicProfiles()->with('owner')
            ->where(fn ($where) => $query->match($where, array_map(fn (string $c) => "characters.{$c}", self::COLUMNS)))
            ->orderBy('name');

        $signedIn = $viewer !== null && ! $viewer->isDeletedMember();

        if ($query->by !== null) {
            match (true) {
                $query->by['kind'] === 'c' => $characters->whereKey($query->by['id']),
                // An account's characters: who plays whom is for members only.
                $signedIn => $characters->where('user_id', $query->by['id']),
                default => $characters->whereRaw('1 = 0'),
            };
        }

        $terms = [...$query->words(), ...$query->phrases()];

        return $characters->paginate($perPage, ['*'], 'page', $page)->through(fn (Character $c) => new SearchResult(
            title: $c->name,
            url: $c->url(),
            excerpt: Excerpt::make(implode(' · ', array_filter([
                $c->occupation, $c->origin, $c->physical_description, $c->psychological_description, $c->powers,
            ])), $terms),
            meta: [
                $c->alias_name ? "Also {$c->alias_name}" : null,
                $c->status->value === 'retired' ? 'Retired' : null,
                $signedIn ? ($c->is_shared || $c->owner === null ? 'Shared character' : 'Character of '.Identity::accountName($c->owner)) : null,
            ],
        ));
    }
}
