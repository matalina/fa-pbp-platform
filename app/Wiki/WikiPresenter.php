<?php

namespace App\Wiki;

use App\Forums\Identity;
use App\Models\Character;
use App\Models\User;
use App\Models\WikiCategory;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the wiki's pages show.
 */
class WikiPresenter
{
    public function __construct(private WikiRenderer $renderer, private WikiAccess $access, private Unsplash $unsplash) {}

    /**
     * @return array<string, mixed>
     */
    public function page(WikiPage $page): array
    {
        $page->loadMissing(['categories', 'editor', 'pastLifeOf']);
        $rendered = $this->renderer->render($page->content);

        return [
            'id' => $page->id,
            'title' => $page->title,
            'slug' => $page->slug,
            'url' => $page->url(),
            'summary' => $page->summary,
            'description' => $page->summary ?: mb_strimwidth((string) $page->search_text, 0, 200, '…'),
            ...$rendered,
            'categories' => $page->categories->map(fn (WikiCategory $c) => ['name' => $c->name, 'url' => $c->url()])->values()->all(),
            'crumbs' => $this->crumbs($page->categories->first()),
            'updatedAt' => $page->updated_at?->toIso8601String(),
            'editedBy' => $page->editor ? Identity::accountName($page->editor) : null,
            'revisions' => $page->revisions_count,
            'isDraft' => $page->is_draft,
            'isPastLife' => $page->is_past_life,
            'pastLifeOf' => $page->pastLifeOf && $page->pastLifeOf->isPublic()
                ? ['name' => $page->pastLifeOf->name, 'url' => $page->pastLifeOf->url()]
                : null,
            'avatar' => $page->is_past_life ? Identity::avatarUrl($page->past_life_avatar) : null,
        ];
    }

    /**
     * Pages this one links to and pages that link here, a few of each.
     *
     * @return array<int, array{title: string, url: string}>
     */
    public function related(WikiPage $page, int $limit = 10): array
    {
        $out = DB::table('wiki_links')->where('wiki_page_id', $page->id)->whereNotNull('target_page_id')->pluck('target_page_id');
        $in = DB::table('wiki_links')->where('target_page_id', $page->id)->pluck('wiki_page_id');
        $ids = $out->merge($in)->unique()->take(40);

        return WikiPage::query()->published()->whereIn('id', $ids)->orderBy('title')->limit($limit)->get(['id', 'title', 'slug'])
            ->map(fn (WikiPage $p) => ['title' => $p->title, 'url' => $p->url()])->values()->all();
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    public function crumbs(?WikiCategory $category): array
    {
        $crumbs = [];
        $seen = [];

        while ($category !== null && ! isset($seen[$category->id])) {
            $seen[$category->id] = true;
            array_unshift($crumbs, ['name' => $category->name, 'url' => $category->url()]);
            $category = $category->parent_id ? WikiCategory::query()->find($category->parent_id) : null;
        }

        return $crumbs;
    }

    /**
     * Every category as a tree, with how many pages each holds.
     *
     * @return array<int, array<string, mixed>>
     */
    public function tree(): array
    {
        $counts = DB::table('wiki_category_page')
            ->join('wiki_pages', 'wiki_pages.id', '=', 'wiki_category_page.wiki_page_id')
            ->where('wiki_pages.kind', WikiPage::WIKI)->where('wiki_pages.is_draft', false)
            ->groupBy('wiki_category_id')->selectRaw('wiki_category_id, count(*) as n')->pluck('n', 'wiki_category_id');

        /** @var Collection<int, WikiCategory> $all */
        $all = WikiCategory::query()->orderBy('position')->orderBy('name')->get();
        $byParent = $all->groupBy(fn (WikiCategory $c) => (int) $c->parent_id);

        $build = function (int $parent, int $depth) use (&$build, $byParent, $counts): array {
            return ($byParent[$parent] ?? collect())->map(fn (WikiCategory $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'url' => $c->url(),
                'description' => $c->description,
                'parentId' => $c->parent_id,
                'pages' => (int) ($counts[$c->id] ?? 0),
                'children' => $depth < 6 ? $build($c->id, $depth + 1) : [],
            ])->values()->all();
        };

        return $build(0, 0);
    }

    /**
     * The categories flattened for a picker: each with its depth.
     *
     * @return list<array{id: int, name: string, depth: int, parentId: int|null}>
     */
    public function flatCategories(): array
    {
        $flat = [];
        $walk = function (array $nodes, int $depth) use (&$walk, &$flat): void {
            foreach ($nodes as $node) {
                $flat[] = ['id' => $node['id'], 'name' => $node['name'], 'depth' => $depth, 'parentId' => $node['parentId']];
                $walk($node['children'], $depth + 1);
            }
        };
        $walk($this->tree(), 0);

        return $flat;
    }

    /**
     * @return array{id: int, title: string, url: string, updatedAt: string|null, summary: string|null}
     */
    public function row(WikiPage $page): array
    {
        return [
            'id' => $page->id,
            'title' => $page->title,
            'url' => $page->url(),
            'updatedAt' => $page->updated_at?->toIso8601String(),
            'summary' => $page->summary ?: (mb_strimwidth((string) $page->search_text, 0, 160, '…') ?: null),
            'isDraft' => $page->is_draft,
        ];
    }

    /**
     * What the block editor needs, for wiki pages and bio pages alike.
     *
     * @return array<string, mixed>
     */
    public function editor(?User $user, bool $bio): array
    {
        return [
            'allowHtml' => ! $bio && $this->access->usesHtmlBlock($user),
            'unsplash' => $this->unsplash->enabled(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function revision(WikiRevision $revision): array
    {
        return [
            'id' => $revision->id,
            'by' => $revision->user ? Identity::accountName($revision->user) : 'The import',
            'byUrl' => $revision->user && ! $revision->user->isDeletedMember() ? $revision->user->profileUrl() : null,
            'at' => $revision->created_at?->toIso8601String(),
            'summary' => $revision->summary,
            'isImport' => $revision->is_import,
            'title' => $revision->title,
            'size' => mb_strlen(WikiHtml::plainText($revision->content)),
        ];
    }

    /**
     * Past lives linked to a character, for its profile.
     *
     * @return array<int, array{id: int, title: string, url: string, avatar: string|null, age: string|null}>
     */
    public function pastLives(Character $character): array
    {
        return WikiPage::query()->published()->where('is_past_life', true)->where('past_life_of_id', $character->id)
            ->with('categories')->orderBy('title')->get()
            ->map(fn (WikiPage $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'url' => $p->url(),
                'avatar' => Identity::avatarUrl($p->past_life_avatar),
                'age' => self::ageOf($p),
            ])->values()->all();
    }

    /**
     * "2nd Age" from a category such as "Past Life - 2nd Age".
     */
    public static function ageOf(WikiPage $page): ?string
    {
        foreach ($page->categories as $category) {
            if (preg_match('/(\d+(?:st|nd|rd|th) Age)/i', $category->name, $m)) {
                return $m[1];
            }
        }

        return null;
    }
}
