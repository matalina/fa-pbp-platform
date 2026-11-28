<?php

namespace App\Import\Site;

use App\Import\MyBB\LinkRewriter;
use App\Import\MyBB\RemoteFiles;
use App\Import\Wiki\WikiImportReport;
use App\Import\Wiki\WikiSource;
use App\Import\Wiki\WordPressConverter;
use App\Models\Upload;
use App\Models\User;
use App\Models\WikiCategory;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use App\Site\SitePages;
use App\Wiki\PageWriter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The old WordPress main site's pages, moved into the new tables (run
 * after fa:import-wiki). Its menu becomes the home page's four sections:
 *
 * - the pages under Setting (Ages, Ascendancy, Story, Channeling and its
 *   rules and strength) become wiki pages, linked from the Setting page;
 *   the two that already had a wiki page (Moscow, Atharim) are folded into
 *   it, the main site's text first;
 * - Get Started, Site Rules, Options, Application and About become site
 *   pages (Get started, Rules, Character options, Application, About us).
 *
 * News posts become threads in the Current Events forum (NewsImporter).
 * Not used: the old chat, contact form, privacy boilerplate, character lists and
 * empty pages. Safe to run again: a page someone has edited on the site
 * is left alone, and a fold is made once.
 */
class SiteImporter
{
    /**
     * WordPress page slug => where it goes.
     *
     * @var array<string, array{to: string, slug?: string, title?: string, category?: string, section?: string, position?: int, intro?: string, menu?: string}>
     */
    public const PLAN = [
        'setting' => ['to' => 'fold', 'slug' => 'moscow', 'menu' => 'Moscow'],
        'ages' => ['to' => 'wiki', 'slug' => 'ages', 'title' => 'Ages', 'category' => 'previous-ages', 'menu' => 'Ages'],
        'ascendancy' => ['to' => 'wiki', 'slug' => 'ascendancy', 'title' => 'Ascendancy', 'category' => 'modern-lore', 'menu' => 'Ascendancy'],
        'story' => ['to' => 'wiki', 'slug' => 'story', 'title' => 'Story', 'category' => 'modern-lore', 'menu' => 'Story'],
        'atharim' => ['to' => 'fold', 'title' => 'Atharim', 'menu' => 'Atharim'],
        'channeling' => ['to' => 'wiki', 'slug' => 'channeling', 'title' => 'Channeling', 'category' => 'abilities', 'menu' => 'Channeling'],
        'rules' => ['to' => 'wiki', 'slug' => 'channeling-rules', 'title' => 'Channeling rules', 'category' => 'abilities', 'menu' => 'Channeling rules'],
        'strength' => ['to' => 'wiki', 'slug' => 'channeling-strength', 'title' => 'Channeling strength', 'category' => 'abilities', 'menu' => 'Channeling strength'],
        'get-started' => ['to' => 'site', 'slug' => 'get-started'],
        'site-rules' => ['to' => 'site', 'slug' => 'rules', 'intro' => 'The community rules will be published here before the site opens. Until then, these are the rules from the old site; staff will revisit them before the site goes live.'],
        'options' => ['to' => 'site', 'slug' => 'options', 'title' => 'Character options', 'section' => 'get-started', 'position' => 2],
        'application' => ['to' => 'site', 'slug' => 'application', 'title' => 'Application', 'section' => 'get-started', 'position' => 3],
        'about' => ['to' => 'site', 'slug' => 'about', 'title' => 'About us', 'section' => 'community', 'position' => 1],
    ];

    /** WordPress pages left out => what replaces them. */
    public const REPLACED = [
        'home-page' => '/',
        'contact' => '/contact-staff',
        'chat' => '/chat',
        'forum' => '/forums',
        'characters' => '/characters',
        'chars' => '/characters',
        'wiki-all' => '/wiki/all',
        'privacy-policy' => '/privacy',
    ];

    private WikiImportReport $report;

    private bool $dry = false;

    private LinkRewriter $rewriter;

    /** @var array<string, string> WordPress image address => local address */
    private array $images = [];

    /** @var array<string, string> WordPress page slug => its new address */
    private array $moved = [];

    public function __construct(private PageWriter $writer, private RemoteFiles $files, private NewsImporter $news) {}

    /**
     * @param  array{dry_run?: bool, fetch?: bool, retry_failed?: bool}  $options
     */
    public function run(WikiSource $source, array $options = []): WikiImportReport
    {
        $this->report = new WikiImportReport;
        $this->dry = (bool) ($options['dry_run'] ?? false);
        $links = (array) config('fa-import.links', []);
        $this->rewriter = new LinkRewriter(
            array_values(array_filter([...($links['own_hosts'] ?? []), ...($links['extra_hosts'] ?? [])])),
            $links['old_forum_hosts'] ?? [],
        );

        if (! $this->dry) {
            SitePages::seedMissing();
        }

        $pages = $source->sitePages();
        $planned = $pages->only(array_keys(self::PLAN));
        $this->report->set('site_pages_found', $pages->count());
        $this->report->set('site_pages_planned', $planned->count());

        foreach (array_diff(array_keys(self::PLAN), $planned->keys()->all()) as $missing) {
            $this->report->note("The WordPress page “{$missing}” wasn’t found.");
        }

        foreach ($pages->except(array_keys(self::PLAN)) as $slug => $page) {
            $this->report->add('site_pages_left_out');
        }

        $authors = $this->authors($source->users());
        $newsPosts = $source->postsInCategory((string) config('fa-import.site.news_category', 'News'));
        $this->fetchImages($planned->values()->merge($newsPosts->values()), (bool) ($options['fetch'] ?? true), (bool) ($options['retry_failed'] ?? false));

        // Where each page ends up, so links between them can follow; the
        // pages left out point at what replaces them.
        $this->moved = self::REPLACED;

        foreach (self::PLAN as $slug => $plan) {
            $this->moved[$slug] = match ($plan['to']) {
                'site' => SitePages::url($plan['slug']),
                'wiki' => '/wiki/'.$plan['slug'],
                default => ($target = $this->foldTarget($plan)) !== null ? $target->url() : '/wiki',
            };
        }

        $converter = new WordPressConverter(fn (string $url) => $this->images[$url] ?? null, fn (string $href) => $this->mapLink($href));

        foreach ($planned as $slug => $wp) {
            $plan = self::PLAN[$slug];
            $html = $converter->convert((string) $wp->post_content)['html'];

            match ($plan['to']) {
                'site' => $this->saveSitePage($wp, $plan, $html, $authors),
                'wiki' => $this->saveWikiPage($wp, $plan, $html, $authors),
                default => $this->fold($wp, $plan, $html, $authors),
            };
        }

        $this->linkSettingPages();

        // News posts become threads in the Current Events forum.
        $this->news->import($newsPosts, $converter, $authors, $this->report, $this->dry);

        foreach ($this->rewriter->counts as $key => $n) {
            $this->report->add("forum_style_{$key}", $n);
        }

        $this->report->unmappedLinks = $this->rewriter->unmapped;

        return $this->report;
    }

    /**
     * An old link's new address: the main site's own pages, wiki pages and
     * the forum as the forum import maps them.
     */
    public function mapLink(string $href): ?string
    {
        $parts = parse_url(html_entity_decode($href));
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        if ($host !== '' && ! preg_match('/(^|\.)thefirstage\.org$/', $host)) {
            return $this->rewriter->map($href);
        }

        if ($host === '' && ! str_starts_with($path, '/')) {
            return null;
        }

        if (preg_match('#^/wiki/([^/]+)/?$#i', $path, $m)) {
            return '/wiki/'.mb_strtolower(rawurldecode($m[1])).$fragment;
        }

        // A Mythos post (/mythos/2019/01/02/naga/): its wiki page, as the wiki import found it.
        if (preg_match('#^/mythos/(?:[^/]+/)*([a-z0-9-]+)/?$#i', $path, $m)) {
            $id = DB::table('wiki_redirects')->where('slug', 'post-'.mb_strtolower($m[1]))->value('wiki_page_id');
            $slug = $id ? WikiPage::query()->whereKey($id)->value('slug') : null;

            return $slug ? "/wiki/{$slug}" : null;
        }

        if (preg_match('#^/([a-z0-9-]+)/?$#i', $path, $m) && isset($this->moved[mb_strtolower($m[1])])) {
            return $this->moved[mb_strtolower($m[1])].$fragment;
        }

        if ($path === '' || $path === '/') {
            return $host === 'thefirstage.org' || $host === 'www.thefirstage.org' || $host === '' ? '/'.$fragment : $this->rewriter->map($href);
        }

        return $host === '' ? null : $this->rewriter->map($href);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<int, int>  $authors
     */
    private function saveSitePage(stdClass $wp, array $plan, string $html, array $authors): void
    {
        $slug = (string) $plan['slug'];
        $page = WikiPage::query()->site()->where('wp_post_id', $wp->ID)->first()
            ?? WikiPage::query()->site()->where('slug', $slug)->first()
            ?? new WikiPage(['kind' => WikiPage::SITE]);

        if (isset($plan['intro'])) {
            $html = '<aside data-type="callout" data-label="To be written"><p>'.e($plan['intro']).'</p></aside>'.$html;
        }

        $system = SitePages::system()[$slug] ?? null;
        $data = [
            'title' => $plan['title'] ?? $system['title'] ?? self::title($wp),
            'slug' => $slug,
            'content' => $html,
            'summary' => $page->summary ?? $system['summary'] ?? (trim(strip_tags((string) $wp->post_excerpt)) ?: null),
            'section' => $plan['section'] ?? $page->section ?? $system['section'] ?? null,
            'position' => $plan['position'] ?? $page->position,
            'is_draft' => false,
        ];

        $this->write($page, $data, $wp, $authors, 'site_pages');
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<int, int>  $authors
     */
    private function saveWikiPage(stdClass $wp, array $plan, string $html, array $authors): void
    {
        $page = WikiPage::query()->wiki()->where('wp_post_id', $wp->ID)->first() ?? new WikiPage(['kind' => WikiPage::WIKI]);
        $slug = $page->slug ?? $this->freeWikiSlug((string) $plan['slug']);
        $category = isset($plan['category']) ? WikiCategory::query()->where('slug', $plan['category'])->value('id') : null;

        $this->moved[(string) $wp->post_name] = '/wiki/'.$slug;
        $this->write($page, [
            'title' => $plan['title'] ?? self::title($wp),
            'slug' => $slug,
            'content' => $html,
            'summary' => $page->summary,
            'categories' => $category !== null ? [(int) $category] : [],
            'is_past_life' => false,
            'is_draft' => false,
        ], $wp, $authors, 'wiki_pages');
    }

    /**
     * The main site's page goes above an existing wiki page's text, once.
     *
     * @param  array<string, mixed>  $plan
     * @param  array<int, int>  $authors
     */
    private function fold(stdClass $wp, array $plan, string $html, array $authors): void
    {
        $page = $this->foldTarget($plan);

        if ($page === null) {
            $this->report->note('No wiki page to fold “'.self::title($wp).'” into; it was left out.');

            return;
        }

        $done = $page->revisions()->get(['id', 'meta'])->contains(fn (WikiRevision $r) => (int) ($r->meta['site_page'] ?? 0) === (int) $wp->ID);

        if ($done) {
            $this->report->add('folds_already_made');

            return;
        }

        $this->report->add('wiki_pages_folded');

        if ($this->dry) {
            return;
        }

        // A cover image stays the page's first block, so it stays the hero.
        $existing = $page->content;
        $cover = '';

        if (preg_match('~^\s*(<div data-type="cover".*?</div>)~s', $existing, $m)) {
            $cover = $m[1];
            $existing = substr($existing, strlen($m[0]));
        }

        $authorId = $authors[(int) ($wp->edit_last ?? 0)] ?? $authors[(int) $wp->post_author] ?? null;
        $revision = $this->writer->save($page, ['content' => $cover.$html.$existing], $authorId ? User::query()->find($authorId) : null, [
            'clean' => true, 'allow_html' => true, 'is_import' => true,
            'note' => 'Added the main site’s “'.self::title($wp).'” page above the wiki text',
        ]);
        $revision->forceFill(['meta' => [...($revision->meta ?? []), 'site_page' => (int) $wp->ID]])->save();
        $page->newQuery()->whereKey($page->id)->update(['site_wp_post_id' => (int) $wp->ID]);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function foldTarget(array $plan): ?WikiPage
    {
        $query = WikiPage::query()->published();

        return isset($plan['slug'])
            ? $query->where('slug', $plan['slug'])->first()
            : $query->where('title', $plan['title'] ?? '')->orderBy('id')->first();
    }

    /**
     * The Setting page lists the setting's wiki pages, in the old menu's
     * order, until someone edits it on the site.
     */
    private function linkSettingPages(): void
    {
        $page = WikiPage::query()->site()->where('slug', 'setting')->first();

        if ($page === null || $this->editedOnSite($page)) {
            return;
        }

        $items = '';

        foreach (self::PLAN as $slug => $plan) {
            if (isset($plan['menu'], $this->moved[$slug]) && str_starts_with($this->moved[$slug], '/wiki/')) {
                $items .= '<li><p><a href="'.e($this->moved[$slug]).'">'.e($plan['menu']).'</a></p></li>';
            }
        }

        $content = SitePages::system()['setting']['content'].($items !== '' ? '<h2>The setting in the wiki</h2><ul>'.$items.'</ul>' : '');

        if ($this->dry || $page->content === $content) {
            return;
        }

        $page->revisions()->delete();
        $this->writer->save($page, ['content' => $content], null, ['is_import' => true, 'note' => 'Linked the setting’s wiki pages']);
        $this->report->add('setting_links');
    }

    /**
     * Saves imported content as the page's one import revision; a page
     * edited on the site is left alone.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $authors
     */
    private function write(WikiPage $page, array $data, stdClass $wp, array $authors, string $counter): void
    {
        if ($page->exists && $this->editedOnSite($page)) {
            $this->report->add('pages_skipped_edited_on_site');

            return;
        }

        $this->report->add($counter);

        if ($this->dry || ($page->exists && $page->content === $data['content'] && $page->title === $data['title'] && (int) $page->wp_post_id === (int) $wp->ID)) {
            return;
        }

        $authorId = $authors[(int) ($wp->edit_last ?? 0)] ?? $authors[(int) $wp->post_author] ?? null;
        $at = self::date($wp->post_modified_gmt ?? null, $wp->post_modified ?? null);

        if ($page->exists) {
            $page->revisions()->delete();
        } else {
            $page->created_at = self::date($wp->post_date_gmt ?? null, $wp->post_date ?? null, $at);
        }

        $page->wp_post_id = (int) $wp->ID;
        $this->writer->save($page, $data, $authorId ? User::query()->find($authorId) : null, [
            'clean' => true, 'allow_html' => true, 'at' => $at, 'is_import' => true, 'note' => 'Imported from the old main site',
        ]);
    }

    private function editedOnSite(WikiPage $page): bool
    {
        return $page->revisions()->where('is_import', false)->exists();
    }

    /**
     * @param  Collection<int, stdClass>  $users
     * @return array<int, int> WordPress user id => login id
     */
    private function authors(Collection $users): array
    {
        $map = [];

        foreach ($users as $wp) {
            $email = mb_strtolower(trim((string) $wp->user_email));
            $login = $email !== '' ? User::query()->whereRaw('lower(email) = ?', [$email])->first() : null;
            $login ??= User::findByName((string) $wp->user_login) ?? User::findByName((string) $wp->display_name);

            if ($login !== null) {
                $map[(int) $wp->ID] = $login->id;
            }
        }

        return $map;
    }

    /**
     * @param  Collection<array-key, stdClass>  $pages
     */
    private function fetchImages(Collection $pages, bool $fetch, bool $retry): void
    {
        $wanted = [];

        foreach ($pages as $page) {
            foreach (WordPressConverter::imageUrls((string) $page->post_content) as $url) {
                $wanted[$url] = ['source' => Upload::SOURCE_WORDPRESS, 'user_id' => null, 'mime_hint' => ''];
            }
        }

        $this->report->set('images_wanted', count($wanted));

        if ($wanted === []) {
            return;
        }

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

        [$done, $failed] = $this->files->configure(
            (int) config('fa-import.files.concurrency', 6),
            (int) config('fa-import.files.timeout', 15),
            (int) config('fa-import.files.max_bytes', 15 * 1024 * 1024),
            $retry,
        )->fetch($wanted, imagesOnly: true);

        foreach ($done as $url => $upload) {
            $this->images[(string) $url] = $upload->url();
        }

        $this->report->set('images_local', count($done));
        $this->report->set('images_failed', count($failed));
        $this->report->failedImages = array_slice($failed, 0, 500, true);
    }

    private function freeWikiSlug(string $slug): string
    {
        for ($base = $slug, $n = 2; WikiPage::query()->wiki()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private static function title(stdClass $wp): string
    {
        return trim(html_entity_decode((string) $wp->post_title, ENT_QUOTES | ENT_HTML5)) ?: 'Untitled';
    }

    private static function date(mixed $gmt, mixed $local, ?Carbon $fallback = null): Carbon
    {
        foreach ([[$gmt, 'UTC'], [$local, (string) config('fa.defaults.timezone', 'UTC')]] as [$value, $zone]) {
            if (is_string($value) && $value !== '' && ! str_starts_with($value, '0000')) {
                return Carbon::parse($value, $zone)->utc();
            }
        }

        return $fallback ?? Carbon::now();
    }
}
