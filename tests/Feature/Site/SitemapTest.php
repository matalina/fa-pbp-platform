<?php

use App\Forums\PostWriter;
use App\Models\Forum;
use App\Models\User;
use App\Models\WikiPage;
use App\Wiki\PageWriter;

test('the sitemap lists what is public and indexable, and leaves out the forums and drafts', function () {
    config(['app.url' => 'https://new.example.test']);
    $writer = app(PageWriter::class);
    $writer->save(new WikiPage(['kind' => WikiPage::WIKI]), ['title' => 'Moscow', 'slug' => 'moscow', 'content' => '<p>City.</p>'], null);
    $writer->save(new WikiPage(['kind' => WikiPage::WIKI]), ['title' => 'Draft', 'slug' => 'draft-page', 'content' => '<p>x</p>', 'is_draft' => true], null);
    $writer->save(new WikiPage(['kind' => WikiPage::SITE]), ['title' => 'Hidden plans', 'slug' => 'hidden-plans', 'content' => '<p>x</p>', 'is_draft' => true], null);
    $thread = app(PostWriter::class)->startThread(User::factory()->create(), Forum::factory()->create(), 'A thread', 'Text.', null);

    $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

    expect($xml)->toContain('<loc>https://new.example.test/</loc>')
        ->toContain('<loc>https://new.example.test/rules</loc>')
        ->toContain('<loc>https://new.example.test/get-started</loc>')
        ->toContain('<loc>https://new.example.test/wiki/moscow</loc>')
        ->toContain('<loc>https://new.example.test/characters</loc>')
        ->not->toContain('/home<')
        ->not->toContain('draft-page')
        ->not->toContain('hidden-plans')
        ->not->toContain("/forums/t/{$thread->id}");
});

test('robots.txt points search engines at the sitemap', function () {
    config(['app.url' => 'https://new.example.test']);

    $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: https://new.example.test/sitemap.xml', false);
});
