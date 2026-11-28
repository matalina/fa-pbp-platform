<?php

namespace App\Import\Wiki;

use App\Characters\ProfileWriter;
use App\Formatting\PostFormatter;
use App\Import\MyBB\LinkRewriter;
use App\Import\MyBB\RemoteFiles;
use App\Import\Profiles\NameMatcher;
use App\Models\Character;
use App\Models\CharacterThread;
use App\Models\Comment;
use App\Models\Forum;
use App\Models\ImportMatch;
use App\Models\Post;
use App\Models\Thread;
use App\Models\Upload;
use App\Models\User;
use App\Models\WikiCategory;
use App\Models\WikiPage;
use App\Wiki\PageWriter;
use App\Wiki\WikiHtml;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Brings the Yada Wiki across from WordPress:
 *
 *  - categories, and every published (and draft) page, converted into the
 *    block editor's blocks, credited to the WordPress authors' logins;
 *  - images downloaded into the uploads library, links rewritten;
 *  - character pages ("Characters - 1st Age") merged into their
 *    characters' bio pages when the match is certain (automatic or
 *    staff-confirmed); the rest stay wiki pages until staff confirm;
 *  - characters with no wiki page get a bio page from their bio thread;
 *  - past lives (the Past Life categories) marked, with the current
 *    character each names suggested for staff to confirm;
 *  - the Mythos posts checked against their wiki pages, anything only the
 *    post has added to the page;
 *  - the story app's excluded threads hidden from characters' Story lists.
 *
 * Safe to run again: staff choices on the review screen are kept, and a
 * page edited on the new site is never overwritten.
 */
class WikiImporter
{
    private WikiImportReport $report;

    private LinkRewriter $rewriter;

    /** @var array<string, string> normalised image address => local address */
    private array $images = [];

    /** @var array<string, string> WordPress slug => new address, for top-level links */
    private array $topLevel = [];

    private bool $dry = false;

    /** Bios move onto characters and the Biographies forum is archived. */
    private bool $mergeThreads = false;

    public function __construct(private PageWriter $writer, private RemoteFiles $files, private PostFormatter $formatter, private ProfileWriter $profiles) {}

    /**
     * @param  array{dry_run?: bool, fetch?: bool, retry_failed?: bool}  $options
     */
    public function run(WikiSource $source, array $options = [], ?callable $progress = null): WikiImportReport
    {
        $this->report = new WikiImportReport;
        $this->dry = (bool) ($options['dry_run'] ?? false);
        $config = (array) config('fa-import.wiki', []);
        $linkConfig = (array) config('fa-import.links', []);
        $this->rewriter = new LinkRewriter(
            array_values(array_filter([...($linkConfig['own_hosts'] ?? []), ...($linkConfig['extra_hosts'] ?? [])])),
            $linkConfig['old_forum_hosts'] ?? [],
        );

        $authors = $this->authors($source->users());
        $categories = $this->categories($source->categories());
        $pages = $source->pages();
        $mythos = $source->postsInCategory((string) ($config['mythos_category'] ?? 'Mythos'));

        $this->report->set('wiki_pages_found', $pages->count());
        $this->report->set('wiki_pages_published', $pages->where('post_status', 'publish')->count());
        $this->report->set('mythos_posts_found', $mythos->count());

        $characterTerms = $this->descendants($source->categories(), (array) ($config['character_categories'] ?? ['characters']));
        $pastLifeTerms = $source->categories()->filter(fn (stdClass $t) => in_array($t->slug, (array) ($config['past_life_categories'] ?? []), true))->keys()->all();

        // Images first, so every page points at its local copies.
        $this->fetchImages($pages, $mythos, (bool) ($options['fetch'] ?? true), (bool) ($options['retry_failed'] ?? false), $progress);

        foreach ($source->topLevelSlugs() as $slug => $type) {
            $this->topLevel[(string) $slug] = $type;
        }

        // Character pages and who they belong to.
        $characters = Character::query()->get()->keyBy('id');
        $matcher = $this->matcher($characters);
        $characterPages = $pages->filter(fn (stdClass $p) => $p->post_status === 'publish' && array_intersect($p->categories, $characterTerms) !== []);
        $merged = $this->matchCharacterPages($characterPages, $matcher, $characters);
        $this->report->set('character_pages', $characterPages->count());

        $stories = [];
        $done = 0;
        $useThreads = (bool) ($config['seed_bios_from_threads'] ?? true);
        $this->mergeThreads = $useThreads && (bool) ($config['merge_bio_threads'] ?? true);
        // Each bio thread's first post, read once: it fills empty profile fields.
        $applications = $useThreads ? $this->applications($characters) : [];

        foreach ($pages as $id => $page) {
            $converted = $this->converter()->convert((string) $page->post_content);
            $stories = [...$stories, ...$converted['stories']];
            $this->report->add($converted['classic'] ? 'pages_classic' : 'pages_blocks');

            $isPastLife = array_intersect($page->categories, $pastLifeTerms) !== [];
            $characterId = $merged[$id] ?? null;

            if ($characterId !== null && $characters->has($characterId)) {
                $html = $converted['html'];

                // The bio thread's leftovers join the wiki page, so the thread can go.
                if ($this->mergeThreads && isset($applications[$characterId])) {
                    $extra = $this->bioBlocks($applications[$characterId]['sections'], $characters[$characterId]);

                    if (trim(strip_tags($extra, '<img>')) !== '') {
                        $html .= '<h2>From the original application</h2>'.$extra;
                        $this->report->add('wiki_bios_with_application_added');
                    }
                }

                $this->saveBio($page, $html, $characters[$characterId], $authors);
            } else {
                $this->saveWikiPage($page, $converted['html'], $isPastLife, $categories, $authors);
            }

            if ($progress && ++$done % 25 === 0) {
                $progress($done, $pages->count());
            }
        }

        $this->matchPastLives($pages, $pastLifeTerms, $matcher, $characters, $merged);
        $this->mergeMythos($mythos, $pages, $authors);
        $this->hideStoryThreads($stories, $characters);

        if ($useThreads) {
            $this->seedBiosFromThreads($characters, $applications);
        }

        if ($this->mergeThreads) {
            $this->retireBioForums($characters, $authors);
        }

        foreach ($this->rewriter->counts as $key => $n) {
            $this->report->add("forum_style_{$key}", $n);
        }

        $this->report->unmappedLinks = $this->rewriter->unmapped;

        return $this->report;
    }

    /**
     * WordPress users → logins: by email, else by name (login or display name).
     *
     * @param  Collection<int, stdClass>  $users
     * @return array<int, int> WordPress user id => login id
     */
    private function authors(Collection $users): array
    {
        $map = [];

        foreach ($users as $wp) {
            $email = mb_strtolower(trim((string) $wp->user_email));
            $login = $email !== '' ? User::query()->whereRaw('lower(email) = ?', [$email])->first() : null;

            foreach ([$wp->user_login, $wp->display_name] as $name) {
                if ($login === null && trim((string) $name) !== '') {
                    $login = User::findByName((string) $name)
                        ?? Character::query()->where('name_key', Character::keyFor((string) $name))->first()?->owner;
                }
            }

            if ($login !== null) {
                $map[(int) $wp->ID] = $login->id;
            } else {
                $this->report->note("WordPress user {$wp->user_login} matches no login; their pages are credited to the import.");
            }
        }

        $this->report->set('authors_matched', count($map));

        return $map;
    }

    /**
     * @param  Collection<int, stdClass>  $terms
     * @return array<int, int> WordPress term id => category id
     */
    private function categories(Collection $terms): array
    {
        $map = [];

        foreach ($terms as $term) {
            $category = WikiCategory::query()->where('wp_term_id', $term->term_id)->first();

            if ($category === null) {
                $slug = Str::slug((string) $term->slug) ?: Str::slug((string) $term->name) ?: 'category';

                for ($base = $slug, $n = 2; WikiCategory::query()->where('slug', $slug)->exists(); $n++) {
                    $slug = "{$base}-{$n}";
                }

                $category = new WikiCategory(['slug' => $slug, 'wp_term_id' => $term->term_id]);
                $this->report->add('categories_created');
            }

            // Names and descriptions edited on the site stay.
            if (! $category->exists) {
                $category->name = html_entity_decode((string) $term->name, ENT_QUOTES | ENT_HTML5);
                $category->description = trim(strip_tags((string) $term->description)) ?: null;
            }

            if (! $this->dry) {
                $category->save();
            }

            $map[(int) $term->term_id] = (int) $category->id;
        }

        foreach ($terms as $term) {
            if ($this->dry || (int) $term->parent === 0 || ! isset($map[(int) $term->parent])) {
                continue;
            }

            WikiCategory::query()->whereKey($map[(int) $term->term_id])->whereNull('parent_id')
                ->update(['parent_id' => $map[(int) $term->parent]]);
        }

        $this->report->set('categories', count($map));

        return $map;
    }

    /**
     * @param  Collection<int, stdClass>  $terms
     * @param  array<mixed>  $slugs
     * @return list<int>
     */
    private function descendants(Collection $terms, array $slugs): array
    {
        $ids = $terms->filter(fn (stdClass $t) => in_array($t->slug, $slugs, true))->keys()->all();

        for ($grew = true; $grew;) {
            $more = $terms->filter(fn (stdClass $t) => in_array((int) $t->parent, $ids, true) && ! in_array((int) $t->term_id, $ids, true))->keys()->all();
            $grew = $more !== [];
            $ids = [...$ids, ...$more];
        }

        return array_map('intval', $ids);
    }

    /**
     * @param  Collection<int, stdClass>  $pages
     * @param  Collection<int, stdClass>  $mythos
     */
    private function fetchImages(Collection $pages, Collection $mythos, bool $fetch, bool $retry, ?callable $progress): void
    {
        $wanted = [];

        foreach ([...$pages->all(), ...$mythos->all()] as $post) {
            foreach ([...WordPressConverter::imageUrls((string) $post->post_content), ...array_filter([$post->thumbnail ?? null])] as $url) {
                $wanted[$url] ??= ['source' => Upload::SOURCE_WORDPRESS, 'user_id' => null, 'mime_hint' => ''];
            }
        }

        // WordPress media that forum posts, messages and signatures link to,
        // so their next import run can point at the copies too.
        $this->report->set('images_wanted_by_wiki', count($wanted));

        foreach ($this->mediaLinkedFromForums() as $url) {
            $wanted[$url] ??= ['source' => Upload::SOURCE_WORDPRESS, 'user_id' => null, 'mime_hint' => ''];
        }

        $this->report->set('images_wanted', count($wanted));

        if (! $fetch || $this->dry) {
            foreach (DB::table('import_fetches')->where('status', 'ok')->whereIn('url_hash', array_map('sha1', array_keys($wanted)))->get() as $row) {
                $upload = Upload::query()->find((int) $row->upload_id);

                if ($upload !== null) {
                    $this->images[(string) $row->url] = $upload->url();
                }
            }

            $this->report->set('images_local', count($this->images));

            return;
        }

        $files = $this->files->configure(
            (int) config('fa-import.files.concurrency', 6),
            (int) config('fa-import.files.timeout', 15),
            (int) config('fa-import.files.max_bytes', 15 * 1024 * 1024),
            $retry,
        );
        [$done, $failed] = $files->fetch($wanted, imagesOnly: true);

        foreach ($done as $url => $upload) {
            $this->images[(string) $url] = $upload->url();
        }

        $this->report->set('images_local', count($done));
        $this->report->set('images_failed', count($failed));
        $this->report->failedImages = array_slice($failed, 0, 500, true);
    }

    /**
     * @return list<string>
     */
    private function mediaLinkedFromForums(): array
    {
        $urls = [];

        foreach ([['posts', 'message'], ['private_messages', 'message'], ['characters', 'signature'], ['users', 'signature']] as [$table, $column]) {
            DB::table($table)->where($column, 'like', '%wp-content/uploads%')->orderBy('id')->select(['id', $column])
                ->chunk(500, function ($rows) use ($column, &$urls) {
                    foreach ($rows as $row) {
                        preg_match_all('~https?://[^\s\[\]"\'<>]+/wp-content/uploads/[^\s\[\]"\'<>]+~i', (string) $row->{$column}, $m);

                        foreach ($m[0] as $url) {
                            $normal = WordPressConverter::normaliseMedia(rtrim($url, '.,;:!?)'));

                            if ($normal !== null && preg_match('/\.(jpe?g|png|gif|webp)$/i', $normal)) {
                                $urls[$normal] = true;
                            }
                        }
                    }
                });
        }

        return array_keys($urls);
    }

    private function converter(): WordPressConverter
    {
        return new WordPressConverter(
            fn (string $url) => $this->images[$url] ?? null,
            fn (string $href) => $this->mapLink($href),
        );
    }

    /**
     * An old link's new address: wiki pages, categories and the full list;
     * a Mythos post leads to its wiki page; forum links as the forum import
     * maps them.
     */
    public function mapLink(string $href): ?string
    {
        $parts = parse_url(html_entity_decode($href));
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        if ($host !== '' && ! preg_match('/(^|\.)(thefirstage\.org|thefirstage\.just-us\.net)$/', $host)) {
            return $this->rewriter->map($href);
        }

        if ($host === '' && ! str_starts_with($path, '/')) {
            return null;
        }

        if (preg_match('#^/wiki/([^/]+)/?$#i', $path, $m)) {
            return '/wiki/'.mb_strtolower(rawurldecode($m[1])).$fragment;
        }

        if (preg_match('#^/wiki_cats/([^/]+)/?$#i', $path, $m)) {
            $slug = WikiCategory::query()->where('slug', mb_strtolower($m[1]))->value('slug');

            return '/wiki/category/'.($slug ?? mb_strtolower($m[1]));
        }

        if (preg_match('#^/wiki-all/?$#i', $path)) {
            return '/wiki/all';
        }

        if (preg_match('#^/([a-z0-9-]+)/?$#i', $path, $m) && isset($this->topLevel[mb_strtolower($m[1])])) {
            // Site pages and posts come across with the main site; Mythos posts merge into wiki pages.
            $redirect = DB::table('wiki_redirects')->where('slug', 'post-'.mb_strtolower($m[1]))->value('wiki_page_id');
            $slug = $redirect ? WikiPage::query()->whereKey($redirect)->value('slug') : null;

            return $slug ? "/wiki/{$slug}" : null;
        }

        return $host === '' ? null : $this->rewriter->map($href);
    }

    /**
     * @param  Collection<int, Character>  $characters
     */
    private function matcher(Collection $characters): NameMatcher
    {
        $matcher = new NameMatcher($characters);
        $threads = Thread::query()->whereIn('id', $characters->pluck('bio_thread_id')->filter())->pluck('subject', 'id');

        foreach ($characters as $character) {
            if ($character->bio_thread_id && isset($threads[$character->bio_thread_id])) {
                $matcher->alias($character->id, (string) $threads[$character->bio_thread_id]);
            }

            if ($character->alias_name) {
                $matcher->alias($character->id, $character->alias_name);
            }
        }

        return $matcher;
    }

    /**
     * Character pages to characters, by title. Automatic and confirmed
     * matches merge into the profile; suggestions wait for staff.
     *
     * @param  Collection<int, stdClass>  $pages
     * @param  Collection<int, Character>  $characters
     * @return array<int, int> WordPress page id => character id (only those that merge)
     */
    private function matchCharacterPages(Collection $pages, NameMatcher $matcher, Collection $characters): array
    {
        $existing = ImportMatch::query()->where('kind', ImportMatch::WIKI_PAGE)->get()->keyBy('source_key');
        $merged = [];
        $taken = [];

        foreach ($pages as $id => $page) {
            $title = trim(html_entity_decode((string) $page->post_title, ENT_QUOTES | ENT_HTML5));
            /** @var ImportMatch|null $match */
            $match = $existing->get((string) $id);

            if ($match?->isDecided()) {
                [$characterId, $status] = [$match->character_id, $match->status];
            } else {
                [$characterId, $status] = $matcher->match($title) ?? [null, ImportMatch::UNMATCHED];
            }

            // Shared NPCs don't have bio pages of their own.
            if ($characterId !== null && ($characters[$characterId]->is_shared ?? false) && $status !== ImportMatch::CONFIRMED) {
                [$characterId, $status] = [null, ImportMatch::UNMATCHED];
            }

            if (! $this->dry) {
                ImportMatch::query()->updateOrCreate(
                    ['kind' => ImportMatch::WIKI_PAGE, 'source_key' => (string) $id],
                    ['source_label' => $title, 'character_id' => $characterId, 'status' => $status, 'data' => ['slug' => $page->post_name, 'url' => '/wiki/'.$page->post_name]],
                );
            }

            $this->report->add("character_pages_{$status}");

            if ($characterId !== null && in_array($status, [ImportMatch::AUTO, ImportMatch::CONFIRMED], true)) {
                if (isset($taken[$characterId])) {
                    $this->report->note("Two wiki pages match {$characters[$characterId]->name}: “{$taken[$characterId]}” and “{$title}”. Only the first is merged; confirm one on the matching screen.");

                    continue;
                }

                $taken[$characterId] = $title;
                $merged[(int) $id] = (int) $characterId;
            }
        }

        $this->report->set('profiles_merged', count($merged));

        return $merged;
    }

    /**
     * @param  array<int, int>  $categories
     * @param  array<int, int>  $authors
     */
    private function saveWikiPage(stdClass $wp, string $html, bool $isPastLife, array $categories, array $authors): void
    {
        $page = WikiPage::query()->where('wp_post_id', $wp->ID)->first() ?? new WikiPage(['kind' => WikiPage::WIKI]);

        // A character page merged by an earlier run, now unmerged: it becomes a wiki page again.
        if ($page->exists && $page->isBio()) {
            if ($this->editedOnSite($page)) {
                $this->report->add('pages_skipped_edited_on_site');

                return;
            }

            if (! $this->dry) {
                Character::query()->where('bio_page_id', $page->id)->update(['bio_page_id' => null, 'legacy_wiki_slug' => null]);
                DB::table('wiki_redirects')->where('slug', mb_strtolower((string) $wp->post_name))->whereNotNull('character_id')->delete();
            }

            $page->kind = WikiPage::WIKI;
        }

        $slug = $page->slug ?? $this->freeSlug((string) $wp->post_name ?: Str::slug((string) $wp->post_title));
        $data = [
            'title' => trim(html_entity_decode((string) $wp->post_title, ENT_QUOTES | ENT_HTML5)) ?: 'Untitled',
            'slug' => $slug,
            'content' => $html,
            'summary' => $wp->description ?? (trim(strip_tags((string) $wp->post_excerpt)) ?: null),
            'categories' => array_values(array_filter(array_map(fn (int $t) => $categories[$t] ?? null, $wp->categories))),
            'is_past_life' => $isPastLife || $page->is_past_life,
            'is_draft' => $wp->post_status !== 'publish',
        ];

        if ($isPastLife && $page->past_life_avatar === null && ($wp->thumbnail ?? null) !== null) {
            $data['past_life_avatar'] = $this->images[$wp->thumbnail] ?? null;
        }

        if ($isPastLife) {
            $this->report->add('past_lives');
        }

        $this->write($page, $data, $wp, $authors, 'wiki_pages');

        if (! $this->dry) {
            foreach ($wp->old_slugs as $old) {
                if ($old !== '' && $old !== $slug && ! WikiPage::query()->wiki()->where('slug', $old)->exists()) {
                    PageWriter::redirect($old, pageId: $page->id);
                }
            }
        }
    }

    /**
     * @param  array<int, int>  $authors
     */
    private function saveBio(stdClass $wp, string $html, Character $character, array $authors): void
    {
        $page = WikiPage::query()->where('wp_post_id', $wp->ID)->first();
        $bio = $character->bio_page_id ? WikiPage::query()->find($character->bio_page_id) : null;

        if ($bio !== null && $page !== null && $bio->id !== $page->id) {
            // The character already has a bio page (seeded from its bio thread, or written on the site).
            if ($this->editedOnSite($bio)) {
                $this->report->note("{$character->name}’s bio was written on the site, so its wiki page stays a wiki page.");
                $this->report->add('profiles_kept_site_bio');

                return;
            }

            if (! $this->dry) {
                $bio->delete();
            }

            $bio = null;
        }

        $page ??= $bio ?? new WikiPage;

        if ($page->exists && $this->editedOnSite($page)) {
            $this->report->add('bios_skipped_edited_on_site');

            return;
        }

        $oldSlug = $page->slug ?? (string) $wp->post_name;
        $page->kind = WikiPage::BIO;
        $page->slug = null;
        $page->wp_post_id = (int) $wp->ID;

        $this->write($page, ['title' => $character->name, 'content' => $html, 'is_past_life' => false, 'is_draft' => false, 'categories' => []], $wp, $authors, 'bios_from_wiki');

        if (! $this->dry) {
            $character->forceFill(['bio_page_id' => $page->id, 'legacy_wiki_slug' => mb_strtolower($oldSlug)])->saveQuietly();
            PageWriter::redirect($oldSlug, characterId: $character->id);

            foreach ($wp->old_slugs as $old) {
                PageWriter::redirect($old, characterId: $character->id);
            }
        }
    }

    /**
     * Saves imported content as the page's one import revision (a re-run
     * replaces it rather than piling up copies).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $authors
     */
    private function write(WikiPage $page, array $data, stdClass $wp, array $authors, string $counter): void
    {
        if ($page->exists && $this->editedOnSite($page)) {
            // Only settings the site never edits are refreshed: nothing.
            $this->report->add('pages_skipped_edited_on_site');

            return;
        }

        $this->report->add($counter);

        if ($this->dry) {
            return;
        }

        $same = $page->exists && $page->content === $data['content'] && $page->title === $data['title'];

        if ($same && array_diff_key($data, array_flip(['content', 'title'])) === []) {
            return;
        }

        $authorId = $authors[(int) ($wp->edit_last ?? 0)] ?? $authors[(int) $wp->post_author] ?? null;
        $author = $authorId ? User::query()->find($authorId) : null;
        $at = self::date($wp->post_modified_gmt ?? null, $wp->post_modified ?? null);

        if ($page->exists) {
            $page->revisions()->delete();
        } else {
            $page->wp_post_id = (int) $wp->ID;
            $page->created_at = self::date($wp->post_date_gmt ?? null, $wp->post_date ?? null, $at);
        }

        $this->writer->save($page, $data, $author, ['clean' => false, 'at' => $at, 'is_import' => true, 'note' => 'Imported from the old wiki']);

        $creator = $authors[(int) $wp->post_author] ?? null;
        $page->newQuery()->whereKey($page->id)->update(['created_by' => $creator]);
    }

    /**
     * A WordPress date: drafts have no GMT date ("0000-00-00 00:00:00"),
     * so the local one stands in, or failing that the fallback.
     */
    private static function date(mixed $gmt, mixed $local, ?Carbon $fallback = null): Carbon
    {
        foreach ([[$gmt, 'UTC'], [$local, (string) config('fa.defaults.timezone', 'UTC')]] as [$value, $zone]) {
            if (is_string($value) && $value !== '' && ! str_starts_with($value, '0000')) {
                return Carbon::parse($value, $zone)->utc();
            }
        }

        return $fallback ?? Carbon::now();
    }

    private function editedOnSite(WikiPage $page): bool
    {
        return $page->revisions()->where('is_import', false)->exists();
    }

    private function freeSlug(string $slug): string
    {
        $slug = mb_strtolower(Str::slug($slug) ?: 'page');

        for ($base = $slug, $n = 2; WikiPage::query()->wiki()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /**
     * Past lives and the current character each names. A "Current
     * incarnation: Name" line with that exact name links automatically;
     * anything looser is a suggestion staff confirm on the matching screen.
     *
     * @param  Collection<int, stdClass>  $pages
     * @param  array<int, int>  $pastLifeTerms
     * @param  Collection<int, Character>  $characters
     * @param  array<int, int>  $merged  WordPress page id => character, for links to merged character pages
     */
    private function matchPastLives(Collection $pages, array $pastLifeTerms, NameMatcher $matcher, Collection $characters, array $merged): void
    {
        $existing = ImportMatch::query()->where('kind', ImportMatch::PAST_LIFE)->get()->keyBy('source_key');
        $slugToCharacter = [];

        foreach ($pages as $id => $page) {
            if (isset($merged[$id])) {
                $slugToCharacter[mb_strtolower((string) $page->post_name)] = $merged[$id];
            }
        }

        foreach ($pages as $id => $wp) {
            if ($wp->post_status !== 'publish' || array_intersect($wp->categories, $pastLifeTerms) === []) {
                continue;
            }

            $title = trim(html_entity_decode((string) $wp->post_title, ENT_QUOTES | ENT_HTML5));
            /** @var ImportMatch|null $match */
            $match = $existing->get((string) $id);

            if ($match?->isDecided()) {
                [$characterId, $status, $why] = [$match->character_id, $match->status, $match->data['why'] ?? null];
            } else {
                [$characterId, $status, $why] = PastLifeMatcher::find((string) $wp->post_content, $matcher, $characters, $slugToCharacter);
            }

            $page = WikiPage::query()->where('wp_post_id', $id)->first();

            if (! $this->dry) {
                ImportMatch::query()->updateOrCreate(
                    ['kind' => ImportMatch::PAST_LIFE, 'source_key' => (string) $id],
                    ['source_label' => $title, 'character_id' => $characterId, 'status' => $status, 'data' => ['slug' => $page?->slug, 'url' => $page ? $page->url() : null, 'why' => $why]],
                );

                // Linked when certain; a page whose link was set on the site keeps it.
                if ($page !== null && ! $page->isBio() && ! $this->editedOnSite($page)) {
                    $linked = in_array($status, [ImportMatch::AUTO, ImportMatch::CONFIRMED], true) ? $characterId : null;
                    $page->newQuery()->whereKey($page->id)->update(['past_life_of_id' => $linked, 'is_past_life' => true]);
                }
            }

            $this->report->add("past_lives_{$status}");
        }
    }

    /**
     * The Mythos posts each have a wiki page already: whatever only the
     * post says is added to the end of the page, and the post's old
     * address leads to the page.
     *
     * @param  Collection<int, stdClass>  $mythos
     * @param  Collection<int, stdClass>  $pages
     * @param  array<int, int>  $authors
     */
    private function mergeMythos(Collection $mythos, Collection $pages, array $authors): void
    {
        $published = $pages->where('post_status', 'publish');
        $byTitle = $published->keyBy(fn (stdClass $p) => NameMatcher::loose(html_entity_decode((string) $p->post_title, ENT_QUOTES | ENT_HTML5)));

        foreach ($mythos as $post) {
            $title = trim(html_entity_decode((string) $post->post_title, ENT_QUOTES | ENT_HTML5));
            $loose = NameMatcher::loose($title);
            // "Chupakabra" is the page "Chupakabras".
            $target = $byTitle->get($loose) ?? $byTitle->get($loose.'s') ?? $byTitle->get(rtrim($loose, 's'));

            // "Bathhouse Bannik" is the page "Bannik": the longest page title inside the post's.
            if ($target === null) {
                $target = $byTitle->filter(fn ($p, string $key) => $key !== '' && preg_match('/\b'.preg_quote($key, '/').'\b/u', $loose))
                    ->sortByDesc(fn ($p, string $key) => mb_strlen($key))->first();
            }

            $page = $target ? WikiPage::query()->where('wp_post_id', $target->ID)->first() : null;

            if ($page === null) {
                $this->report->mythos[] = ['post' => $title, 'page' => null, 'added' => 0];
                $this->report->add('mythos_unmatched');

                continue;
            }

            $converted = $this->converter()->convert((string) $post->post_content);
            $have = WikiHtml::plainText($page->content);
            $haveLoose = NameMatcher::loose($have);
            $extra = [];
            $doc = WikiHtml::parse($converted['html']);

            foreach (iterator_to_array($doc->body->children ?? []) as $block) {
                $text = NameMatcher::loose((string) $block->textContent);
                $hasImage = $block->querySelector('img') !== null || strtolower($block->localName) === 'img';

                if ($text === '' && ! $hasImage) {
                    continue;
                }

                // Already on the page (as text, or the same image)?
                $imageSrc = $hasImage ? (string) ($block->querySelector('img')?->getAttribute('src') ?? '') : '';

                if (($text !== '' && str_contains($haveLoose, $text)) || ($text === '' && $imageSrc !== '' && str_contains($page->content, $imageSrc))) {
                    continue;
                }

                $extra[] = $block->outerHTML;
            }

            $this->report->mythos[] = ['post' => $title, 'page' => $page->title, 'added' => count($extra)];
            $this->report->add('mythos_merged');

            if ($this->dry) {
                continue;
            }

            PageWriter::redirect('post-'.mb_strtolower((string) $post->post_name), pageId: $page->id);

            if ($extra === [] || $this->editedOnSite($page) || str_contains($page->content, 'data-mythos="'.$post->ID.'"')) {
                continue;
            }

            // Marked so a re-run doesn't add it twice; the cleaner keeps the text, not the marker.
            $page->content .= implode('', $extra);
            $this->writer->save($page, ['content' => $page->content], null, ['clean' => true, 'allow_html' => true, 'is_import' => true, 'note' => "Added what only the Mythos post “{$title}” had"]);
            $this->report->add('mythos_blocks_added', count($extra));
        }
    }

    /**
     * The story app's embed listed a character's threads minus the ones
     * its player excluded: those are hidden from the new Story list.
     *
     * @param  list<array{character: int, exclude: list<int>}>  $stories
     * @param  Collection<int, Character>  $characters
     */
    private function hideStoryThreads(array $stories, Collection $characters): void
    {
        foreach ($stories as $story) {
            if (! $characters->has($story['character'])) {
                continue;
            }

            foreach ($story['exclude'] as $threadId) {
                if (! Thread::query()->whereKey($threadId)->exists()) {
                    continue;
                }

                $this->report->add('story_threads_hidden');

                if (! $this->dry) {
                    CharacterThread::query()->firstOrCreate(
                        ['character_id' => $story['character'], 'thread_id' => $threadId],
                        ['action' => CharacterThread::HIDDEN],
                    );
                }
            }
        }
    }

    /**
     * Characters with a bio thread but no wiki page: the thread's first
     * post (the old application) fills the profile fields it can (only
     * empty ones, and never a profile edited on the site), and whatever
     * has no field (the Biography itself, family, history) becomes the
     * bio page's blocks. The thread stays linked from the profile.
     *
     * @param  Collection<int, Character>  $characters
     * @param  array<int, array{sections: list<array{label: string|null, text: string}>, found: int, post: Post}>  $applications
     */
    private function seedBiosFromThreads(Collection $characters, array $applications): void
    {
        $fresh = Character::query()->whereIn('id', array_keys($applications))->get()->keyBy('id');

        foreach ($fresh as $character) {
            $page = $character->bio_page_id ? WikiPage::query()->find($character->bio_page_id) : null;

            // A bio from a wiki page, or one written on the site, stays as it is.
            if ($page !== null && ($page->wp_post_id !== null || $this->editedOnSite($page))) {
                continue;
            }

            $parsed = $applications[$character->id];
            $post = $parsed['post'];
            $this->report->add($parsed['found'] === 0 ? 'bios_all_blocks' : 'bios_fields_found');
            $html = $this->bioBlocks($parsed['sections'], $character);

            if (trim(strip_tags($html, '<img>')) === '') {
                $this->report->add('bios_nothing_left_for_blocks');

                if ($page !== null && ! $this->dry) {
                    $character->forceFill(['bio_page_id' => null])->saveQuietly();
                    $page->delete();
                }

                continue;
            }

            $this->report->add('bios_from_threads');

            if ($this->dry) {
                continue;
            }

            if ($page !== null) {
                $page->revisions()->delete();
            }

            $page ??= new WikiPage(['kind' => WikiPage::BIO]);
            $this->writer->save($page, ['title' => $character->name, 'content' => $html], $character->owner, [
                'allow_html' => false, 'at' => $post->created_at, 'is_import' => true, 'note' => 'Started from the bio thread',
            ]);
            $character->forceFill(['bio_page_id' => $page->id])->saveQuietly();
        }
    }

    /**
     * Reads every character's bio thread (its first post, the old
     * application) once, and fills the profile's empty fields from it.
     *
     * @param  Collection<int, Character>  $characters
     * @return array<int, array{sections: list<array{label: string|null, text: string}>, found: int, post: Post}>
     */
    private function applications(Collection $characters): array
    {
        $out = [];
        $fresh = Character::query()->whereIn('id', $characters->keys())->whereNotNull('bio_thread_id')->with('gods')->get();

        foreach ($fresh as $character) {
            $thread = Thread::query()->find($character->bio_thread_id);
            $post = $thread?->first_post_id ? Post::query()->find($thread->first_post_id) : null;

            if ($post === null) {
                continue;
            }

            $parsed = BioThreadParser::parse((string) $post->message);
            $this->report->add('bio_threads_read');
            $filled = $this->fillProfile($character, $parsed['fields']);
            $this->report->add('profile_fields_filled_from_threads', $filled);

            if ($filled > 0) {
                $this->report->add('profiles_filled_from_threads');
            }

            $out[$character->id] = ['sections' => $parsed['sections'], 'found' => $parsed['found'], 'post' => $post];
        }

        return $out;
    }

    /**
     * The Biographies forum goes: replies to each character's bio thread
     * become comments on the character, bios that belong to no single
     * character (NPCs, second bios) become wiki pages in the NPCs category
     * (or join an NPC page that already has that name), each thread's
     * address leads to where it went, and the forum is archived for staff.
     *
     * @param  Collection<int, Character>  $characters
     * @param  array<int, int>  $authors
     */
    private function retireBioForums(Collection $characters, array $authors): void
    {
        $roots = (array) config('fa-import.forums.keep_character_forums', []);
        $forums = Forum::query()->get()->filter(fn (Forum $f) => in_array($f->id, $roots, true) || array_intersect($roots, $f->ancestorIds()) !== []);

        if ($forums->isEmpty()) {
            return;
        }

        $chosen = Character::query()->whereNotNull('bio_thread_id')->get(['id', 'first_name', 'last_name', 'name', 'bio_thread_id'])->keyBy('bio_thread_id');
        $threads = Thread::query()->whereIn('forum_id', $forums->pluck('id'))->whereNull('moved_to_id')->visible()->orderBy('id')->get();
        $npcs = $this->dry ? null : WikiCategory::query()->firstOrCreate(['slug' => 'npcs'], ['name' => 'NPCs', 'position' => 99]);
        $byTitle = WikiPage::query()->wiki()->get(['id', 'title', 'slug', 'wp_post_id', 'source_thread_id', 'content'])
            ->keyBy(fn (WikiPage $p) => NameMatcher::loose($p->title));

        foreach ($threads as $thread) {
            $first = $thread->first_post_id ? Post::query()->find($thread->first_post_id) : null;
            $replies = Post::query()->visible()->where('thread_id', $thread->id)->whereKeyNot((int) $thread->first_post_id)->orderBy('created_at')->orderBy('id')->get();
            $character = $chosen->get($thread->id);

            if ($character !== null) {
                $target = [Comment::CHARACTER, $character->id, $character->url()];
                $this->report->add('bio_threads_on_characters');
            } else {
                if ($first === null) {
                    continue;
                }

                $page = $this->npcPage($thread, $first, $byTitle, $npcs, $authors);
                $target = [Comment::WIKI_PAGE, $page->id, $page->url()];
                $this->report->add('npc_bios_to_wiki');
            }

            foreach ($replies as $reply) {
                $this->report->add('replies_to_comments');

                if (! $this->dry) {
                    Comment::query()->updateOrCreate(['from_post_id' => $reply->id], [
                        'commentable_type' => $target[0],
                        'commentable_id' => $target[1],
                        'user_id' => $reply->user_id,
                        'character_id' => $reply->character_id,
                        'message' => $reply->message,
                        'created_at' => $reply->created_at,
                        'updated_at' => $reply->edited_at ?? $reply->created_at,
                    ]);
                }
            }

            if (! $this->dry) {
                $thread->forceFill(['redirect_to' => $target[2]])->saveQuietly();
            }
        }

        if (! $this->dry) {
            Forum::query()->whereIn('id', $forums->pluck('id'))->update(['is_archived' => true]);
        }

        $this->report->set('bio_forums_archived', $forums->count());
    }

    /**
     * An NPC's bio thread as a wiki page in NPCs: a new page, or added to
     * the NPC page that already has its name (once).
     *
     * @param  Collection<string, WikiPage>  $byTitle
     * @param  array<int, int>  $authors
     */
    private function npcPage(Thread $thread, Post $first, Collection $byTitle, ?WikiCategory $npcs, array $authors): WikiPage
    {
        $title = trim((string) preg_replace('/\s*\((?:npc|deceased|retired)\)\s*$/i', '', $thread->subject)) ?: $thread->subject;
        $html = $this->formatter->renderText((string) $first->message, $first->character_id, null);
        $existing = WikiPage::query()->where('source_thread_id', $thread->id)->first();
        $named = $existing === null ? $byTitle->get(NameMatcher::loose($title)) : null;

        if ($this->dry) {
            return $existing ?? $named ?? new WikiPage(['slug' => 'dry-run']);
        }

        // The NPC already has a wiki page: the application joins it, once.
        if ($named !== null && $named->source_thread_id === null) {
            if (! $this->editedOnSite($named) && ! str_contains($named->content, 'From the original application')) {
                $this->writer->save($named, ['content' => $named->content.'<h2>From the original application</h2>'.$html], null, [
                    'is_import' => true, 'note' => 'Added the bio thread from the forum',
                ]);
            }

            $this->report->add('npc_bios_joined_pages');

            return $named;
        }

        $page = $existing ?? new WikiPage(['kind' => WikiPage::WIKI]);

        if ($page->exists && $this->editedOnSite($page)) {
            return $page;
        }

        if ($page->exists) {
            $page->revisions()->delete();
        }

        $page->source_thread_id = $thread->id;
        $user = $first->user_id ? User::query()->find($first->user_id) : null;
        $this->writer->save($page, [
            'title' => $title,
            'slug' => $page->slug ?? $this->freeSlug($title),
            'content' => $html,
            'categories' => $npcs ? [$npcs->id] : [],
        ], $user, ['is_import' => true, 'at' => $first->created_at, 'note' => 'Moved from the Biographies forum']);
        $this->report->add('npc_bios_new_pages');

        return $page;
    }

    /**
     * Fills a character's empty profile fields; returns how many it filled.
     *
     * @param  array<string, mixed>  $fields
     */
    private function fillProfile(Character $character, array $fields): int
    {
        if ($character->profile_edited_at !== null) {
            return 0;
        }

        $data = [];

        foreach ($fields as $field => $value) {
            $empty = match ($field) {
                'gods' => $character->gods->isEmpty(),
                'is_channeler', 'is_reborn' => ! $character->{$field},
                default => $character->{$field} === null || $character->{$field} === '',
            };

            if ($empty) {
                $data[$field] = $value instanceof \BackedEnum ? $value->value : $value;
            }
        }

        // The flags only count when they came with something.
        $count = count(array_diff_key($data, array_flip(['is_channeler', 'is_reborn'])));

        if ($count > 0 && ! $this->dry) {
            $this->profiles->save($character, $data, null, isImport: true);
        }

        return $count;
    }

    /**
     * The bio page from what had no field: a short "Label: value" stays a
     * line, a longer part gets its label as a heading. The Biography needs
     * no heading of its own (the profile already has one).
     *
     * @param  list<array{label: string|null, text: string}>  $sections
     */
    private function bioBlocks(array $sections, Character $character): string
    {
        // Runs of short "Label: value" lines become one paragraph each run.
        $parts = [];

        foreach ($sections as $section) {
            $label = $section['label'];
            $text = trim($section['text']);
            $short = ! str_contains($text, "\n") && mb_strlen(BioThreadParser::plain($text)) <= 120;
            $last = array_key_last($parts);

            if ($label !== null && $short) {
                $line = "[b]{$label}:[/b] {$text}";

                if ($last !== null && $parts[$last]['lines']) {
                    $parts[$last]['text'] .= "\n".$line;
                } else {
                    $parts[] = ['heading' => null, 'text' => $line, 'lines' => true];
                }

                continue;
            }

            $heading = $label !== null && ! in_array(mb_strtolower($label), ['biography', 'bio', 'the story goes', 'background'], true)
                ? rtrim($label, ':') : null;
            $parts[] = ['heading' => $heading, 'text' => $text, 'lines' => false];
        }

        $html = '';

        foreach ($parts as $part) {
            $html .= ($part['heading'] !== null ? '<h2>'.e($part['heading']).'</h2>' : '')
                .$this->formatter->renderText($part['text'], $character->id, $character->name);
        }

        return $html;
    }
}
