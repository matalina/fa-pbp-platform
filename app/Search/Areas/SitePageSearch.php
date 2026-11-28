<?php

namespace App\Search\Areas;

use App\Models\User;
use App\Models\WikiPage;
use App\Search\Excerpt;
use App\Search\SearchArea;
use App\Search\SearchQuery;
use App\Search\SearchResult;
use App\Site\SitePages;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The main site's pages (rules, how to join and so on), by title and
 * text. All public; drafts never show.
 */
class SitePageSearch implements SearchArea
{
    public function key(): string
    {
        return 'pages';
    }

    public function label(): string
    {
        return 'Site pages';
    }

    public function availableTo(?User $viewer): bool
    {
        return true;
    }

    public function search(SearchQuery $query, ?User $viewer, int $perPage, int $page): LengthAwarePaginator
    {
        $terms = [...$query->words(), ...$query->phrases()];

        return WikiPage::query()->site()->where('is_draft', false)->where('slug', '!=', SitePages::HOME)
            ->where(fn ($where) => $query->match($where, ['wiki_pages.title', 'wiki_pages.search_text']))
            ->orderBy('title')
            ->paginate($perPage, ['*'], 'page', $page)
            ->through(fn (WikiPage $p) => new SearchResult(
                title: $p->title,
                url: $p->url(),
                excerpt: Excerpt::make((string) $p->search_text, $terms),
                meta: [$p->section !== null ? (SitePages::SECTIONS[$p->section] ?? null) : null],
            ));
    }
}
