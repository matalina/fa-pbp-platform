<?php

namespace App\Wiki;

use App\Models\Character;
use App\Models\User;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Saves block-editor pages. Every save is a revision (who, when, what it
 * said, an optional note), so any earlier version can be looked at and
 * brought back. Saving also refreshes the page's links, its plain text
 * for search, and remembers an old address when a page is renamed.
 */
class PageWriter
{
    public function __construct(private WikiHtml $html) {}

    /**
     * @param  array{title?: string, slug?: string|null, content?: string, summary?: string|null, section?: string|null, position?: int, categories?: array<int>, is_past_life?: bool, past_life_of_id?: int|null, past_life_avatar?: string|null, template?: string|null, is_draft?: bool}  $data
     * @param  array{allow_html?: bool, note?: string|null, at?: Carbon|null, is_import?: bool, clean?: bool}  $options
     */
    public function save(WikiPage $page, array $data, ?User $user, array $options = []): WikiRevision
    {
        return DB::transaction(function () use ($page, $data, $user, $options) {
            $oldSlug = $page->exists ? $page->getOriginal('slug') : null;

            if (array_key_exists('content', $data)) {
                $content = (string) $data['content'];
                $page->content = ($options['clean'] ?? true)
                    ? $this->html->clean($content, (bool) ($options['allow_html'] ?? false) && ! $page->isBio())
                    : $content;
            }

            $page->forceFill(array_intersect_key($data, array_flip(['title', 'slug', 'summary', 'section', 'position', 'is_past_life', 'past_life_of_id', 'past_life_avatar', 'template', 'is_draft'])));

            if (! $page->is_past_life) {
                $page->past_life_of_id = null;
            }

            $page->search_text = WikiHtml::plainText($page->content);
            $page->updated_by = $user?->id;

            if (! $page->exists) {
                $page->created_by = $user?->id;
            }

            if (isset($options['at'])) {
                $page->timestamps = false;
                $page->updated_at = $options['at'];
                $page->created_at ??= $options['at'];
            }

            $page->save();
            $page->timestamps = true;

            if (array_key_exists('categories', $data)) {
                $page->categories()->sync(array_values(array_unique(array_map('intval', $data['categories']))));
            }

            // Old /wiki/ addresses: wiki pages only (a site page's address is its own).
            $isWiki = $page->kind === WikiPage::WIKI;

            if ($isWiki && $oldSlug !== null && $page->slug !== null && $oldSlug !== $page->slug) {
                self::redirect($oldSlug, pageId: $page->id);
            }

            if ($isWiki && $page->slug !== null) {
                // A page now lives here, so an old redirect from this address would hide it.
                DB::table('wiki_redirects')->where('slug', $page->slug)->delete();
            }

            $this->refreshLinks($page);

            $revision = new WikiRevision;
            $revision->forceFill([
                'wiki_page_id' => $page->id,
                'user_id' => $user?->id,
                'title' => $page->title,
                'content' => $page->content,
                'summary' => isset($options['note']) && trim((string) $options['note']) !== '' ? mb_substr(trim((string) $options['note']), 0, 250) : null,
                'meta' => [
                    'categories' => $page->categories()->pluck('wiki_categories.id')->all(),
                    'past_life_of_id' => $page->past_life_of_id,
                    'is_past_life' => $page->is_past_life,
                ],
                'is_import' => (bool) ($options['is_import'] ?? false),
                'created_at' => $options['at'] ?? now(),
            ])->save();

            $page->newQuery()->whereKey($page->id)->update(['revisions_count' => $page->revisions()->count()]);
            $page->revisions_count = $page->revisions()->count();

            return $revision;
        });
    }

    /**
     * A character's bio page, made on first save.
     */
    public function saveBio(Character $character, string $content, User $user, ?string $note = null): WikiRevision
    {
        $page = $character->bio_page_id ? WikiPage::query()->find($character->bio_page_id) : null;
        $page ??= new WikiPage(['kind' => WikiPage::BIO]);

        $revision = $this->save($page, ['title' => $character->name, 'content' => $content], $user, ['note' => $note]);

        if ($character->bio_page_id !== $page->id) {
            $character->forceFill(['bio_page_id' => $page->id])->saveQuietly();
        }

        return $revision;
    }

    /**
     * Brings back an earlier version as a new revision; nothing is lost.
     */
    public function restore(WikiPage $page, WikiRevision $revision, User $user): WikiRevision
    {
        $meta = $revision->meta ?? [];
        $data = ['title' => $revision->title, 'content' => $revision->content];

        if (! $page->isBio() && isset($meta['categories'])) {
            $data['categories'] = array_map('intval', (array) $meta['categories']);
        }

        return $this->save($page, $data, $user, [
            'clean' => false,
            'note' => 'Restored the version of '.$revision->created_at?->format('j M Y, H:i'),
        ]);
    }

    public static function redirect(string $slug, ?int $pageId = null, ?int $characterId = null): void
    {
        DB::table('wiki_redirects')->updateOrInsert(
            ['slug' => mb_strtolower($slug)],
            ['wiki_page_id' => $pageId, 'character_id' => $characterId, 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /**
     * Which pages and characters this page links to.
     */
    public function refreshLinks(WikiPage $page): void
    {
        preg_match_all('~href="/wiki/([^/"?#]+)~', $page->content, $wiki);
        preg_match_all('~href="/characters/(\d+)~', $page->content, $characters);

        $slugs = array_values(array_unique(array_map(fn (string $s) => mb_strtolower(rawurldecode($s)), $wiki[1])));
        $pageIds = $slugs === [] ? [] : WikiPage::query()->wiki()->whereIn('slug', $slugs)->pluck('id')->all();
        $redirects = $slugs === [] ? collect() : DB::table('wiki_redirects')->whereIn('slug', $slugs)->get();
        $pageIds = [...$pageIds, ...$redirects->pluck('wiki_page_id')->filter()->all()];
        $characterIds = [...array_map('intval', $characters[1]), ...$redirects->pluck('character_id')->filter()->all()];
        $characterIds = $characterIds === [] ? [] : Character::query()->whereIn('id', array_unique($characterIds))->pluck('id')->all();

        DB::table('wiki_links')->where('wiki_page_id', $page->id)->delete();

        $rows = [
            ...array_map(fn ($id) => ['wiki_page_id' => $page->id, 'target_page_id' => (int) $id, 'target_character_id' => null], array_values(array_unique(array_diff($pageIds, [$page->id])))),
            ...array_map(fn ($id) => ['wiki_page_id' => $page->id, 'target_page_id' => null, 'target_character_id' => (int) $id], array_values(array_unique($characterIds))),
        ];

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('wiki_links')->insert($chunk);
        }
    }
}
