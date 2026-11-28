<?php

use App\Enums\Permission;
use App\Models\Group;
use App\Models\User;
use App\Models\WikiPage;
use App\Site\SitePages;
use App\Wiki\PageWriter;
use Inertia\Testing\AssertableInertia as Assert;

function siteEditor(): User
{
    $group = Group::factory()->create(['name' => 'Site editors']);
    $group->grant(Permission::EditSitePages);
    $user = User::factory()->create();
    $group->members()->attach($user);

    return $user;
}

function sitePage(string $slug): WikiPage
{
    return WikiPage::query()->site()->where('slug', $slug)->firstOrFail();
}

test('the pages that always exist are there from the start, at their addresses', function (string $path, string $title) {
    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('site/Show')
        ->where('page.title', $title)
        ->has('page.description'));
})->with([
    ['/rules', 'Rules'],
    ['/terms', 'Terms of service'],
    ['/privacy', 'Privacy'],
    ['/credits', 'Credits'],
    ['/setting', 'Setting'],
    ['/get-started', 'Get started'],
    ['/stories', 'Our game stories'],
    ['/community', 'Community'],
]);

test('placeholder text is marked to be written, and the terms have room for the content licence', function () {
    expect(sitePage('rules')->content)->toContain('data-label="To be written"')
        ->and(sitePage('terms')->content)->toContain('<h2>Content licence</h2>')
        ->and(sitePage('terms')->content)->toContain('royalty-free licence')
        ->and(sitePage('privacy')->content)->toContain('<h2>Cookies</h2>');

    // Sign-up and the Welcome back page still link the rules and terms by name.
    expect(route('rules', absolute: false))->toBe('/rules')
        ->and(route('terms', absolute: false))->toBe('/terms');
});

test('the credits page lists the software from the project’s dependencies', function () {
    $this->get('/credits')->assertInertia(fn (Assert $page) => $page
        ->where('software', fn ($list) => collect($list)->contains(fn ($s) => $s['name'] === 'laravel/framework' && $s['kind'] === 'PHP')
            && collect($list)->contains(fn ($s) => $s['name'] === 'vue' && $s['kind'] === 'JavaScript')));
    $this->get('/rules')->assertInertia(fn (Assert $page) => $page->where('software', null));
});

test('the home site page lives at /, and unknown addresses are a 404', function () {
    $this->get('/home')->assertRedirect('/');
    $this->get('/no-such-page')->assertNotFound();
    $this->get('/no/such/page')->assertNotFound();
});

test('site editors who aren’t staff add a page, filed under a section', function () {
    $editor = siteEditor();

    $this->actingAs($editor)->get('/pages')->assertOk()->assertInertia(fn (Assert $page) => $page->component('site/Index')->has('pages', count(SitePages::system())));
    $this->actingAs($editor)->get('/pages/new?section=get-started')->assertOk()->assertInertia(fn (Assert $page) => $page->where('page.section', 'get-started'));

    $this->actingAs($editor)->post('/pages', [
        'title' => 'Character options',
        'slug' => '',
        'content' => '<p>Citizen, military or official.</p><script>alert(1)</script>',
        'summary' => 'Who you can play.',
        'section' => 'get-started',
        'position' => 2,
        'is_draft' => false,
    ])->assertRedirect('/character-options');

    $page = sitePage('character-options');
    expect($page->content)->toBe('<p>Citizen, military or official.</p>')
        ->and($page->revisions()->count())->toBe(1);

    auth()->logout();
    $this->get('/character-options')->assertOk()->assertInertia(fn (Assert $p) => $p->where('page.sectionUrl', '/get-started')->where('canEdit', false));
    $this->get('/get-started')->assertInertia(fn (Assert $p) => $p
        ->where('isSection', true)
        ->where('sectionPages', fn ($list) => collect($list)->pluck('title')->all() === ['Rules', 'Character options', 'Terms of service']));
});

test('drafts are seen by site editors only', function () {
    $editor = siteEditor();
    $this->actingAs($editor)->post('/pages', ['title' => 'Secret plans', 'content' => '<p>Soon.</p>', 'section' => 'community', 'is_draft' => true])->assertRedirect('/secret-plans');

    $this->actingAs($editor)->get('/secret-plans')->assertOk();
    $this->actingAs($editor)->get('/community')->assertInertia(fn (Assert $p) => $p->where('sectionPages.0.title', 'Secret plans'));

    auth()->logout();
    $this->get('/secret-plans')->assertNotFound();
    $this->get('/community')->assertInertia(fn (Assert $p) => $p->where('sectionPages', []));
});

test('addresses the site already uses are refused, and the pages that always exist keep theirs', function () {
    $editor = siteEditor();

    foreach (['forums', 'wiki', 'pages', 'login', 'rules'] as $taken) {
        $this->actingAs($editor)->post('/pages', ['title' => 'Mine', 'slug' => $taken, 'content' => '<p>x</p>'])->assertSessionHasErrors('slug');
    }

    $this->actingAs($editor)->put('/pages/rules', ['title' => 'House rules', 'slug' => 'house-rules', 'content' => '<p>Be kind.</p>', 'is_draft' => true])->assertRedirect('/rules');

    expect(sitePage('rules'))->title->toBe('House rules')->is_draft->toBeFalse();
});

test('a site page and a wiki page can share an address', function () {
    app(PageWriter::class)->save(new WikiPage(['kind' => WikiPage::WIKI]), ['title' => 'Setting', 'slug' => 'setting', 'content' => '<p>The wiki one.</p>'], null);

    $this->get('/wiki/setting')->assertOk()->assertInertia(fn (Assert $p) => $p->component('wiki/Show'));
    $this->get('/setting')->assertOk()->assertInertia(fn (Assert $p) => $p->component('site/Show'));
});

test('only site editors and admins edit site pages', function () {
    $wikiOnly = User::factory()->create();
    Group::wikiEditors()->members()->attach($wikiOnly);
    $staff = User::factory()->staff()->create();

    $this->get('/pages/rules/edit')->assertRedirect('/login');
    $this->actingAs($wikiOnly)->get('/pages/rules/edit')->assertForbidden();
    $this->actingAs($staff)->get('/pages/rules/edit')->assertForbidden();
    $this->actingAs($wikiOnly)->put('/pages/rules', ['title' => 'Hacked', 'content' => '<p>x</p>'])->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get('/pages/rules/edit')->assertOk()->assertInertia(fn (Assert $p) => $p->where('page.isSystem', true));
});

test('every save is in the public history, and an earlier version can come back', function () {
    $editor = siteEditor();
    $this->actingAs($editor)->put('/pages/privacy', ['title' => 'Privacy', 'content' => '<p>First words.</p>', 'note' => 'First go']);
    $this->actingAs($editor)->put('/pages/privacy', ['title' => 'Privacy', 'content' => '<p>Second words.</p>']);
    $first = sitePage('privacy')->revisions()->where('summary', 'First go')->firstOrFail();

    auth()->logout();
    $this->get('/pages/privacy/history')->assertOk()->assertInertia(fn (Assert $p) => $p->component('wiki/History')->has('revisions', 3)->where('canRestore', false));
    $this->get("/pages/privacy/history/{$first->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('page.restoreUrl', "/pages/privacy/history/{$first->id}/restore"));

    $this->actingAs($editor)->post("/pages/privacy/history/{$first->id}/restore")->assertRedirect('/privacy');
    expect(sitePage('privacy')->content)->toBe('<p>First words.</p>');
});

test('site editors find the site pages from their account menu', function () {
    $this->actingAs(siteEditor())->get('/')->assertInertia(fn (Assert $p) => $p->where('sitePages', true));
    $this->actingAs(User::factory()->create())->get('/')->assertInertia(fn (Assert $p) => $p->where('sitePages', false));
});

test('site pages are found by the site search', function () {
    $this->actingAs(siteEditor())->post('/pages', ['title' => 'Joining guide', 'content' => '<p>Write an application with care.</p>', 'section' => 'get-started']);
    auth()->logout();

    $results = $this->get('/search?q=application&area=pages')->assertOk()->inertiaProps('results');

    expect(collect($results)->firstWhere('key', 'pages')['items'][0]['title'] ?? null)->toBe('Joining guide');
});

test('drafts of site pages are kept apart from wiki drafts', function () {
    $editor = siteEditor();

    $this->actingAs($editor)->put('/forums/drafts', ['key' => 'page:0', 'subject' => 'New page', 'message' => '<p>Half written.</p>'])->assertSuccessful();
    $this->actingAs($editor)->get('/pages/new')->assertInertia(fn (Assert $p) => $p->where('draftKey', 'page:0')->where('draft.message', '<p>Half written.</p>'));
});

test('contact staff opens a message to the staff account, after logging in', function () {
    $staff = User::factory()->create(['name' => 'Ascendancy']);

    $this->get('/contact-staff')->assertRedirect('/login');
    $this->actingAs(User::factory()->create())->get('/contact-staff')->assertRedirect("/messages/new?to={$staff->id}");
});
