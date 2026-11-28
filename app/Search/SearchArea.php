<?php

namespace App\Search;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * One part of the site search covers: forum posts, character profiles,
 * accounts now; the wiki, site pages and private messages later (each a
 * class like these, added to Search::AREAS). An area must only ever
 * return what the viewer may open.
 */
interface SearchArea
{
    /** The filter value and tab: "forums", "characters"… */
    public function key(): string;

    public function label(): string;

    /** Whether the viewer can search this area at all (private messages: members only). */
    public function availableTo(?User $viewer): bool;

    /**
     * @return LengthAwarePaginator<int, SearchResult>
     */
    public function search(SearchQuery $query, ?User $viewer, int $perPage, int $page): LengthAwarePaginator;
}
