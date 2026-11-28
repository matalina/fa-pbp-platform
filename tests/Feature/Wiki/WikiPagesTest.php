<?php

use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use App\Models\WikiCategory;
use App\Models\WikiPage;
use App\Wiki\PageWriter;
use App\Wiki\WikiHtml;
use App\Wiki\WikiRenderer;
use Inertia\Testing\AssertableInertia as Assert;

function wikiEditor(): User
{
    $user = User::factory()->create();
    Group::wikiEditors()->members()->attach($user);

    return $user;
}

function wikiPage(array $data = [], ?User $by = null): WikiPage
{
    $page = new WikiPage(['kind' => WikiPage::WIKI]);
    app(PageWriter::class)->save($page, [
        'title' => 'Underground City',
        'slug' => 'underground-city',
        'content' => '<p>Tunnels under Moscow.</p>',
        ...$data,
    ], $by);

    return $page->fresh();
}

test('the cleaner keeps our blocks and drops scripts, styles and unknown wrappers', function () {
    $html = app(WikiHtml::class)->clean(
        '<h1>Title</h1><p style="color:red" onclick="x()">Hello <span class="big">there</span><script>alert(1)</script></p>'
        .'<div class="wrap"><p>inside</p></div>'
        .'<div data-type="quick-facts" data-title="Bannik"><dl><dt>Origin</dt><dd>Russia</dd></dl></div>'
        .'<div data-type="embed" data-provider="youtube" data-id="dQw4w9WgXcQ"></div>'
        .'<div data-type="embed" data-provider="vimeo" data-id="1"></div>'
        .'<a href="javascript:alert(1)">bad</a>'
        .'<div data-type="html"><p class="note" onmouseover="x()">custom</p><iframe src="https://example.com"></iframe></div>',
    );

    expect($html)->toContain('<h2>Title</h2>')
        ->toContain('<p>Hello there</p>')
        ->toContain('<p>inside</p>')
        ->toContain('data-type="quick-facts"')
        ->toContain('data-id="dQw4w9WgXcQ"')
        ->not->toContain('vimeo')
        ->not->toContain('script')
        ->not->toContain('onclick')
        ->not->toContain('javascript:')
        ->not->toContain('style=')
        // HTML blocks only where they're allowed (Wiki editors).
        ->not->toContain('custom');

    $allowed = app(WikiHtml::class)->clean('<div data-type="html"><p class="note" onmouseover="x()" style="background:url(http://track.example)">custom</p><iframe src="https://example.com"></iframe></div>', allowHtmlBlocks: true);

    expect($allowed)->toContain('<div data-type="html"><p class="note">custom</p></div>');
});

test('the renderer moves Quick facts beside the text, anchors headings and follows links', function () {
    $character = Character::factory()->create(['first_name' => 'Testa', 'last_name' => 'Example']);
    wikiPage(['title' => 'Kremlin', 'slug' => 'kremlin', 'content' => '<p>Walls.</p>']);
    PageWriter::redirect('testa-example', characterId: $character->id);

    $out = app(WikiRenderer::class)->render(
        '<div data-type="cover" data-position="50% 20%"><img src="/storage/a.jpg" alt="City"></div>'
        .'<div data-type="quick-facts"><dl><dt>Origin</dt><dd>Moscow</dd></dl></div>'
        .'<h2>Lore</h2><p><a href="/wiki/kremlin">Kremlin</a>, <a href="/wiki/testa-example">Testa</a> and <a href="/wiki/nowhere">nowhere</a>.</p><h2>Lore</h2>',
    );

    expect($out['cover'])->toBe(['src' => '/storage/a.jpg', 'alt' => 'City', 'position' => '50% 20%'])
        ->and($out['facts']['rows'])->toBe([['label' => 'Origin', 'value' => 'Moscow']])
        ->and($out['toc'])->toBe([['id' => 'lore', 'text' => 'Lore'], ['id' => 'lore-2', 'text' => 'Lore']])
        ->and($out['html'])->toContain('href="/wiki/kremlin"')
        ->toContain('href="'.$character->url().'"')
        ->toContain('class="wiki-missing"')
        ->not->toContain('quick-facts');
});

test('wiki pages are public, and drafts are only for Wiki editors', function () {
    $page = wikiPage();
    $draft = wikiPage(['title' => 'Secret plans', 'slug' => 'secret-plans', 'is_draft' => true]);

    $this->get('/wiki/underground-city')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('wiki/Show')
        ->where('page.title', 'Underground City')
        ->where('canEdit', false));

    $this->get('/wiki')->assertOk()->assertInertia(fn (Assert $p) => $p->where('total', 1));
    $this->get('/wiki/all')->assertOk();
    $this->get('/wiki/secret-plans')->assertNotFound();
    $this->actingAs(wikiEditor())->get('/wiki/secret-plans')->assertOk();
    expect($page->revisions_count)->toBe(1)->and($draft->is_draft)->toBeTrue();
});

test('Wiki editors create and edit pages; every save is a revision that can be brought back', function () {
    $editor = wikiEditor();
    $category = WikiCategory::query()->create(['name' => 'Moscow', 'slug' => 'moscow']);

    $this->actingAs($editor)->post('/wiki', [
        'title' => 'Red Square',
        'slug' => '',
        'content' => '<p>First words.</p><script>x</script>',
        'categories' => [$category->id],
    ])->assertRedirect('/wiki/red-square');

    $page = WikiPage::query()->where('slug', 'red-square')->sole();
    expect($page->content)->toBe('<p>First words.</p>')
        ->and($page->categories->pluck('id')->all())->toBe([$category->id]);

    $this->actingAs($editor)->put('/wiki/red-square', [
        'title' => 'Red Square',
        'slug' => 'krasnaya-ploshchad',
        'content' => '<p>Second words.</p>',
        'note' => 'Rewrote it',
    ])->assertRedirect('/wiki/krasnaya-ploshchad');

    // The old address leads to the renamed page.
    $this->get('/wiki/red-square')->assertRedirect('/wiki/krasnaya-ploshchad');

    $first = $page->revisions()->reorder()->oldest('id')->first();
    $this->get('/wiki/krasnaya-ploshchad/history')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('wiki/History')->has('revisions', 2)->where('revisions.0.summary', 'Rewrote it'));

    $this->actingAs($editor)->post("/wiki/krasnaya-ploshchad/history/{$first->id}/restore")->assertRedirect();

    expect($page->fresh()->content)->toBe('<p>First words.</p>')
        ->and($page->fresh()->revisions_count)->toBe(3);
});

test('members who are not Wiki editors cannot edit, and only editors keep HTML blocks', function () {
    $page = wikiPage();
    $member = User::factory()->create();

    $this->actingAs($member)->get('/wiki/underground-city/edit')->assertForbidden();
    $this->actingAs($member)->put('/wiki/underground-city', ['title' => 'X', 'content' => '<p>x</p>'])->assertForbidden();
    $this->actingAs($member)->post('/wiki', ['title' => 'X', 'content' => '<p>x</p>'])->assertForbidden();

    $this->actingAs(wikiEditor())->put('/wiki/underground-city', [
        'title' => 'Underground City',
        'slug' => 'underground-city',
        'content' => '<p>x</p><div data-type="html"><p>custom</p></div>',
    ])->assertRedirect();

    expect($page->fresh()->content)->toContain('<div data-type="html"><p>custom</p></div>');
});

test('the old WordPress addresses for the full list and categories redirect', function () {
    WikiCategory::query()->create(['name' => 'Bestiary', 'slug' => 'bestiary']);

    $this->get('/wiki-all')->assertRedirect('/wiki/all');
    $this->get('/wiki_cats/bestiary')->assertRedirect('/wiki/category/bestiary');
    $this->get('/wiki/category/bestiary')->assertOk();
});

test('the wiki is searchable', function () {
    wikiPage(['content' => '<p>Catacombs and forgotten rivers.</p>']);

    $results = $this->get('/search?q=catacombs&area=wiki')->assertOk()->inertiaProps('results');

    expect(collect($results)->firstWhere('key', 'wiki')['items'][0]['title'])->toBe('Underground City');
});
