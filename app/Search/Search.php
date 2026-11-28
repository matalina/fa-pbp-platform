<?php

namespace App\Search;

use App\Models\User;
use App\Search\Areas\AccountSearch;
use App\Search\Areas\CharacterSearch;
use App\Search\Areas\ForumSearch;
use App\Search\Areas\MessageSearch;
use App\Search\Areas\SitePageSearch;
use App\Search\Areas\WikiSearch;

/**
 * The site search: one box over every area except chat. Add an area (the
 * wiki and site pages, private messages) by writing a SearchArea and
 * listing it here; the page, filters and tests pick it up.
 */
class Search
{
    /** @var array<int, class-string<SearchArea>> */
    public const AREAS = [
        ForumSearch::class,
        CharacterSearch::class,
        WikiSearch::class,
        SitePageSearch::class,
        AccountSearch::class,
        MessageSearch::class,
    ];

    /**
     * @return array<string, SearchArea>
     */
    public function areas(?User $viewer): array
    {
        $out = [];

        foreach (self::AREAS as $class) {
            $area = app($class);

            if ($area->availableTo($viewer)) {
                $out[$area->key()] = $area;
            }
        }

        return $out;
    }
}
