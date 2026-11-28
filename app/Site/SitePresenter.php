<?php

namespace App\Site;

use App\Models\WikiPage;
use App\Wiki\WikiPresenter;

/**
 * What a main site page shows: the wiki page view (blocks, cover, Quick
 * facts, contents) plus, on a section page, the site pages filed under it.
 */
class SitePresenter
{
    public function __construct(private WikiPresenter $wiki) {}

    /**
     * @return array<string, mixed>
     */
    public function page(WikiPage $page): array
    {
        $view = $this->wiki->page($page);

        return [
            ...$view,
            'section' => $page->section,
            'sectionTitle' => $page->section !== null ? (SitePages::SECTIONS[$page->section] ?? null) : null,
            'sectionUrl' => $page->section !== null ? SitePages::url($page->section) : null,
            'historyUrl' => "/pages/{$page->slug}/history",
            'editUrl' => "/pages/{$page->slug}/edit",
        ];
    }

    /**
     * The pages listed on a section page, in their order.
     *
     * @return array<int, array{title: string, url: string, summary: string|null}>
     */
    public function sectionPages(string $section, bool $withDrafts = false): array
    {
        return WikiPage::query()->site()->where('section', $section)
            ->when(! $withDrafts, fn ($q) => $q->where('is_draft', false))
            ->orderBy('position')->orderBy('title')
            ->get(['id', 'kind', 'title', 'slug', 'summary', 'search_text', 'is_draft'])
            ->map(fn (WikiPage $p) => [
                'title' => $p->title,
                'url' => $p->url(),
                'summary' => $p->summary ?: (mb_strimwidth((string) $p->search_text, 0, 160, '…') ?: null),
                'isDraft' => $p->is_draft,
            ])->values()->all();
    }

    /**
     * Every site page, for Site editors' list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return WikiPage::query()->site()->with('editor')->orderBy('title')->get()
            ->map(fn (WikiPage $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'url' => $p->url(),
                'editUrl' => "/pages/{$p->slug}/edit",
                'section' => $p->section !== null ? (SitePages::SECTIONS[$p->section] ?? null) : null,
                'isSystem' => SitePages::isSystem((string) $p->slug),
                'isDraft' => $p->is_draft,
                'updatedAt' => $p->updated_at?->toIso8601String(),
            ])->values()->all();
    }
}
