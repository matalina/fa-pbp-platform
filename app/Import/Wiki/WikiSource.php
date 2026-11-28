<?php

namespace App\Import\Wiki;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The old WordPress site, read-only: Yada Wiki pages and their
 * categories, the media library's addresses, the Mythos posts and the
 * WordPress users who wrote it all.
 */
class WikiSource
{
    public const POST_TYPE = 'yada_wiki';

    public const TAXONOMY = 'wiki_cats';

    public function __construct(private string $connection, private string $prefix = 'wp_') {}

    public static function fromConfig(): ?self
    {
        $connection = config('fa-import.wordpress.connection');

        return $connection ? new self($connection, (string) config('fa-import.wordpress.prefix', 'wp_')) : null;
    }

    /**
     * @return Collection<int, stdClass>
     */
    public function users(): Collection
    {
        return $this->table('users')->get(['ID', 'user_login', 'user_email', 'display_name'])->keyBy('ID');
    }

    /**
     * @return Collection<int, stdClass> term_id => {term_id, name, slug, parent, description}
     */
    public function categories(): Collection
    {
        return $this->table('term_taxonomy as tt')
            ->join($this->prefix.'terms as t', 't.term_id', '=', 'tt.term_id')
            ->where('tt.taxonomy', self::TAXONOMY)
            ->orderBy('t.name')
            ->get(['t.term_id', 't.name', 't.slug', 'tt.parent', 'tt.description', 'tt.term_taxonomy_id'])
            ->keyBy('term_id');
    }

    /**
     * Published and draft wiki pages, with their categories, featured image and old slugs.
     *
     * @return Collection<int, stdClass>
     */
    public function pages(): Collection
    {
        $pages = $this->table('posts')
            ->where('post_type', self::POST_TYPE)
            ->whereIn('post_status', ['publish', 'draft'])
            ->orderBy('ID')
            ->get(['ID', 'post_title', 'post_name', 'post_content', 'post_excerpt', 'post_status', 'post_author', 'post_date_gmt', 'post_modified_gmt', 'post_date', 'post_modified'])
            ->keyBy('ID');

        $this->attach($pages);

        return $pages;
    }

    /**
     * Posts in a category (Mythos), with the same extras as pages.
     *
     * @return Collection<int, stdClass>
     */
    public function postsInCategory(string $name): Collection
    {
        $posts = $this->table('posts as p')
            ->join($this->prefix.'term_relationships as r', 'r.object_id', '=', 'p.ID')
            ->join($this->prefix.'term_taxonomy as tt', 'tt.term_taxonomy_id', '=', 'r.term_taxonomy_id')
            ->join($this->prefix.'terms as t', 't.term_id', '=', 'tt.term_id')
            ->where('p.post_type', 'post')->where('p.post_status', 'publish')
            ->where('tt.taxonomy', 'category')->where('t.name', $name)
            ->orderBy('p.ID')
            ->get(['p.ID', 'p.post_title', 'p.post_name', 'p.post_content', 'p.post_author', 'p.post_date_gmt', 'p.post_modified_gmt'])
            ->keyBy('ID');

        $this->attach($posts);

        return $posts;
    }

    /**
     * The main site's published WordPress pages, by slug.
     *
     * @return Collection<string, stdClass>
     */
    public function sitePages(): Collection
    {
        $pages = $this->table('posts')
            ->where('post_type', 'page')->where('post_status', 'publish')
            ->orderBy('ID')
            ->get(['ID', 'post_title', 'post_name', 'post_content', 'post_excerpt', 'post_status', 'post_author', 'post_date_gmt', 'post_modified_gmt', 'post_date', 'post_modified'])
            ->keyBy('ID');

        $this->attach($pages);

        return $pages->keyBy(fn (stdClass $p) => (string) $p->post_name);
    }

    /**
     * Slugs of everything WordPress served at the top level (posts and
     * pages), for links like thefirstage.org/{slug}/.
     *
     * @return array<string, string> slug => post type
     */
    public function topLevelSlugs(): array
    {
        return $this->table('posts')->whereIn('post_type', ['post', 'page'])->where('post_status', 'publish')
            ->pluck('post_type', 'post_name')->all();
    }

    /**
     * @param  Collection<int, stdClass>  $posts
     */
    private function attach(Collection $posts): void
    {
        $ids = $posts->keys()->all();

        if ($ids === []) {
            return;
        }

        $terms = $this->table('term_relationships as r')
            ->join($this->prefix.'term_taxonomy as tt', 'tt.term_taxonomy_id', '=', 'r.term_taxonomy_id')
            ->whereIn('r.object_id', $ids)->where('tt.taxonomy', self::TAXONOMY)
            ->get(['r.object_id', 'tt.term_id'])->groupBy('object_id');

        $meta = $this->table('postmeta')->whereIn('post_id', $ids)
            ->whereIn('meta_key', ['_thumbnail_id', '_wp_old_slug', '_edit_last', '_yoast_wpseo_metadesc'])
            ->get(['post_id', 'meta_key', 'meta_value'])->groupBy('post_id');

        $thumbIds = $meta->flatten(1)->where('meta_key', '_thumbnail_id')->pluck('meta_value')->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();
        $thumbs = $thumbIds === [] ? collect() : $this->table('postmeta')->whereIn('post_id', $thumbIds)->where('meta_key', '_wp_attached_file')->pluck('meta_value', 'post_id');

        foreach ($posts as $id => $post) {
            $rows = $meta->get($id, collect());
            $thumb = (int) ($rows->firstWhere('meta_key', '_thumbnail_id')->meta_value ?? 0);
            $post->categories = ($terms->get($id) ?? collect())->pluck('term_id')->map(fn ($v) => (int) $v)->all();
            $post->old_slugs = $rows->where('meta_key', '_wp_old_slug')->pluck('meta_value')->map(fn ($v) => (string) $v)->all();
            $post->edit_last = (int) ($rows->firstWhere('meta_key', '_edit_last')->meta_value ?? 0);
            $post->description = trim((string) ($rows->firstWhere('meta_key', '_yoast_wpseo_metadesc')->meta_value ?? '')) ?: null;
            $post->thumbnail = $thumb && isset($thumbs[$thumb]) ? 'https://thefirstage.org/wp-content/uploads/'.ltrim((string) $thumbs[$thumb], '/') : null;
        }
    }

    private function table(string $table): Builder
    {
        return DB::connection($this->connection)->table($this->prefix.$table);
    }
}
