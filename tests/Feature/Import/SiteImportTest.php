<?php

use App\Import\Site\SiteImporter;
use App\Import\Wiki\WikiImportReport;
use App\Import\Wiki\WikiSource;
use App\Models\User;
use App\Models\WikiCategory;
use App\Models\WikiPage;
use App\Wiki\PageWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * A made-up WordPress main site shaped like the real one: setting pages
 * under its menu, Get Started, Site Rules, Options and pages left out.
 */
beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Http::fake(['*' => Http::response('', 404)]);

    config([
        'database.connections.wp_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'fa-import.wordpress.connection' => 'wp_fake',
    ]);

    $wp = Schema::connection('wp_fake');
    $wp->create('wp_users', function (Blueprint $t) {
        $t->id('ID');
        $t->string('user_login');
        $t->string('user_email');
        $t->string('display_name');
    });
    $wp->create('wp_posts', function (Blueprint $t) {
        $t->id('ID');
        foreach (['post_title', 'post_name', 'post_status', 'post_type'] as $c) {
            $t->string($c);
        }
        $t->longText('post_content');
        $t->text('post_excerpt')->default('');
        $t->unsignedBigInteger('post_author')->default(0);
        foreach (['post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt'] as $c) {
            $t->dateTime($c)->default('2024-01-02 03:04:05');
        }
    });
    $wp->create('wp_postmeta', function (Blueprint $t) {
        $t->id('meta_id');
        $t->unsignedBigInteger('post_id');
        $t->string('meta_key');
        $t->longText('meta_value');
    });
    $wp->create('wp_term_taxonomy', function (Blueprint $t) {
        $t->id('term_taxonomy_id');
        $t->unsignedBigInteger('term_id');
        $t->string('taxonomy');
    });
    $wp->create('wp_term_relationships', function (Blueprint $t) {
        $t->unsignedBigInteger('object_id');
        $t->unsignedBigInteger('term_taxonomy_id');
    });
    $wp->create('wp_terms', function (Blueprint $t) {
        $t->id('term_id');
        $t->string('name');
        $t->string('slug');
    });

    $this->editor = User::factory()->create(['email' => 'editor@example.test', 'name' => 'Editor']);
    $db = DB::connection('wp_fake');
    $db->table('wp_users')->insert(['ID' => 7, 'user_login' => 'editor', 'user_email' => 'editor@example.test', 'display_name' => 'Editor']);

    $page = fn (int $id, string $slug, string $title, string $content, string $status = 'publish') => $db->table('wp_posts')->insert([
        'ID' => $id, 'post_name' => $slug, 'post_title' => $title, 'post_status' => $status, 'post_type' => 'page', 'post_content' => $content, 'post_author' => 7,
    ]);
    $page(85, 'setting', 'Setting', '<!-- wp:paragraph --><p>Moscow on the main site, with <a href="https://thefirstage.org/ages/">the Ages</a>.</p><!-- /wp:paragraph -->');
    $page(76, 'ages', 'Ages', '<!-- wp:paragraph --><p>The Age of Legends came first.</p><!-- /wp:paragraph -->');
    $page(69, 'get-started', 'Get Started', '<!-- wp:paragraph --><p>Joining is easy. <a href="https://thefirstage.org/contact/">Ask us</a>.</p><!-- /wp:paragraph -->');
    $page(74, 'site-rules', 'Site Rules', '<!-- wp:paragraph --><p>Write in third person.</p><!-- /wp:paragraph -->');
    $page(72, 'options', 'Options', '<p>Citizen or military.</p>');
    $page(184, 'chat', 'Chat', '<p>Join our IRC channel.</p>');
    $page(3034, 'new-application', 'New Application', '<p>A draft.</p>', 'draft');
    $db->table('wp_posts')->insert(['ID' => 500, 'post_name' => 'big-news', 'post_title' => 'Big news', 'post_status' => 'publish', 'post_type' => 'post', 'post_content' => '<p>News post.</p>']);

    // The wiki import already made the Moscow page.
    $this->moscow = new WikiPage(['kind' => WikiPage::WIKI]);
    app(PageWriter::class)->save($this->moscow, ['title' => 'Moscow', 'slug' => 'moscow', 'content' => '<div data-type="cover" data-position="50% 50%"><img src="/storage/m.jpg" alt=""></div><p>The wiki’s Moscow text.</p>'], null, ['is_import' => true]);
    WikiCategory::query()->create(['name' => 'Previous Ages', 'slug' => 'previous-ages']);
});

function importSite(): WikiImportReport
{
    return app(SiteImporter::class)->run(WikiSource::fromConfig(), ['fetch' => false]);
}

test('the main site’s pages move into site pages and wiki pages', function () {
    $report = importSite();

    $rules = WikiPage::query()->site()->where('slug', 'rules')->firstOrFail();
    $start = WikiPage::query()->site()->where('slug', 'get-started')->firstOrFail();
    $options = WikiPage::query()->site()->where('slug', 'options')->firstOrFail();
    $ages = WikiPage::query()->wiki()->where('slug', 'ages')->firstOrFail();

    expect($report->counts)->toMatchArray(['site_pages' => 3, 'wiki_pages' => 1, 'wiki_pages_folded' => 1, 'site_pages_left_out' => 1])
        // Rules: the note that they're still to be written, then the old rules.
        ->and($rules->content)->toStartWith('<aside data-type="callout" data-label="To be written">')
        ->and($rules->content)->toContain('Write in third person.')
        ->and($rules->title)->toBe('Rules')
        ->and($start->content)->toContain('href="/contact-staff"')
        ->and($start->wp_post_id)->toBe(69)
        ->and($options->title)->toBe('Character options')
        ->and($options->section)->toBe('get-started')
        ->and($ages->categories->pluck('slug')->all())->toBe(['previous-ages'])
        ->and($ages->revisions()->first()->user_id)->toBe($this->editor->id)
        ->and(WikiPage::query()->where('title', 'Chat')->exists())->toBeFalse();

    // Moscow: the cover stays first, then the main site's text, then the wiki's.
    $moscow = $this->moscow->fresh();
    expect($moscow->content)->toStartWith('<div data-type="cover"')
        ->and(strpos($moscow->content, 'Moscow on the main site'))->toBeLessThan(strpos($moscow->content, 'The wiki’s Moscow text.'))
        ->and($moscow->content)->toContain('href="/wiki/ages"')
        ->and($moscow->site_wp_post_id)->toBe(85);

    // The Setting page links the setting's wiki pages.
    expect(WikiPage::query()->site()->where('slug', 'setting')->value('content'))
        ->toContain('<a href="/wiki/moscow">Moscow</a>')
        ->toContain('<a href="/wiki/ages">Ages</a>');

    $this->get('/options')->assertOk();
    $this->get('/get-started')->assertOk();
});

test('running it again changes nothing, and leaves pages edited on the site alone', function () {
    importSite();
    $editor = User::factory()->admin()->create();
    $rules = WikiPage::query()->site()->where('slug', 'rules')->firstOrFail();
    app(PageWriter::class)->save($rules, ['content' => '<p>Our own rules.</p>'], $editor);

    $again = importSite();

    expect($again->counts['folds_already_made'] ?? 0)->toBe(1)
        ->and($again->counts['pages_skipped_edited_on_site'] ?? 0)->toBe(1)
        ->and($rules->fresh()->content)->toBe('<p>Our own rules.</p>')
        ->and(substr_count($this->moscow->fresh()->content, 'Moscow on the main site'))->toBe(1)
        ->and(WikiPage::query()->wiki()->where('slug', 'like', 'ages%')->count())->toBe(1);
});

test('a fold is made again if the wiki import replaced the page', function () {
    importSite();
    // What a re-run of the wiki import does to a page nobody edited on the site.
    $this->moscow->revisions()->delete();
    app(PageWriter::class)->save($this->moscow, ['content' => '<p>The wiki’s Moscow text.</p>'], null, ['is_import' => true]);

    importSite();

    expect(substr_count($this->moscow->fresh()->content, 'Moscow on the main site'))->toBe(1);
});
