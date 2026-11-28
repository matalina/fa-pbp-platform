<?php

namespace App\Search\Areas;

use App\Models\User;
use App\Models\WikiPage;
use App\Search\Excerpt;
use App\Search\SearchArea;
use App\Search\SearchQuery;
use App\Search\SearchResult;
use App\Wiki\WikiPresenter;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Wiki pages, by title and text. Every published page is public, so
 * everyone searches all of them; drafts never show.
 */
class WikiSearch implements SearchArea
{
    public function key(): string
    {
        return 'wiki';
    }

    public function label(): string
    {
        return 'Wiki';
    }

    public function availableTo(?User $viewer): bool
    {
        return true;
    }

    public function search(SearchQuery $query, ?User $viewer, int $perPage, int $page): LengthAwarePaginator
    {
        $terms = [...$query->words(), ...$query->phrases()];

        return WikiPage::query()->published()->with('categories')
            ->where(fn ($where) => $query->match($where, ['wiki_pages.title', 'wiki_pages.search_text']))
            ->orderBy('title')
            ->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (WikiPage $p) => new SearchResult(
                title: $p->title,
                url: $p->url(),
                excerpt: Excerpt::make((string) $p->search_text, $terms),
                meta: [
                    $p->categories->first()?->name,
                    $p->is_past_life ? 'Past life'.(($age = WikiPresenter::ageOf($p)) ? " · {$age}" : '') : null,
                ],
            ));
    }
}
