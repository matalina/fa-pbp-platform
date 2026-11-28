<?php

use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Thread;
use App\Models\User;
use App\Models\WikiPage;
use App\Site\HomeFeed;
use App\Support\SiteSettings;
use App\Wiki\PageWriter;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function currentEventsForum(): Forum
{
    $forum = Forum::factory()->ic()->create(['name' => 'Current Events']);
    app(SiteSettings::class)->set('current_events_forum', $forum->id);

    return $forum;
}

test('the home page has the four section cards, with their pages’ summaries', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->where('sections', fn ($cards) => collect($cards)->pluck('title')->all() === ['Setting', 'Get started', 'Our game stories', 'Community']
            && collect($cards)->pluck('url')->all() === ['/setting', '/get-started', '/stories', '/community']
            && collect($cards)->every(fn ($c) => filled($c['text'])))
        ->whereNot('intro', null)
        ->where('editUrl', null));
});

test('in game current events are the newest threads of the Current Events forum, with their opening lines', function () {
    $forum = currentEventsForum();
    $writer = app(PostWriter::class);
    $staff = User::factory()->create(['name' => 'Ascendancy']);
    $old = $writer->startThread($staff, $forum, 'Border closure', 'Entrance into the CCD has been restricted. [img]https://example.test/x.png[/img]', null);
    Thread::query()->whereKey($old->id)->update(['created_at' => now()->subWeek()]);
    $writer->startThread($staff, $forum, 'The snow cataclysm', 'Moscow was struck by an [b]unprecedented[/b] snowfall.', null);
    $writer->startThread($staff, $forum, 'A mature event', 'Not for everyone.', null, ['nsfw' => true]);
    $writer->startThread($staff, Forum::factory()->create(), 'Somewhere else', 'Other news.', null);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('currentEvents.forum.url', $forum->url())
        ->has('currentEvents.threads', 2)
        ->where('currentEvents.threads.0.title', 'The snow cataclysm')
        ->where('currentEvents.threads.0.excerpt', 'Moscow was struck by an unprecedented snowfall.')
        ->where('currentEvents.threads.0.by', 'Ascendancy')
        ->where('currentEvents.threads.1.excerpt', 'Entrance into the CCD has been restricted.'));

    $adult = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $this->actingAs($adult)->get('/')->assertInertia(fn (Assert $page) => $page->has('currentEvents.threads', 3));
});

test('current events stay empty when the forum is private to the visitor', function () {
    $group = Group::factory()->create();
    $forum = Forum::factory()->privateTo($group)->create();
    app(SiteSettings::class)->set('current_events_forum', $forum->id);
    app(PostWriter::class)->startThread(User::factory()->create(), $forum, 'Secret', 'Hidden news.', null);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('currentEvents.forum', null)->where('currentEvents.threads', []));
});

test('the latest threads and wiki pages are filtered by what the visitor may see', function () {
    $writer = app(PostWriter::class);
    $author = User::factory()->create();
    $character = Character::factory()->for($author, 'owner')->create(['first_name' => 'Laszlo', 'last_name' => 'Example']);
    $writer->startThread($author, Forum::factory()->create(['name' => 'Greater Moscow']), 'Connections', 'Open scene.', $character);
    $writer->startThread($author, Forum::factory()->membersOnly()->create(), 'Members talk', 'Hi.', null);
    $writer->startThread($author, Forum::factory()->privateTo(Group::factory()->create())->create(), 'Staff room', 'Plans.', null);

    $pages = app(PageWriter::class);
    $pages->save(new WikiPage(['kind' => WikiPage::WIKI]), ['title' => 'Hades', 'slug' => 'hades', 'content' => '<p>God.</p>'], null);
    $pages->save(new WikiPage(['kind' => WikiPage::WIKI]), ['title' => 'Unfinished', 'slug' => 'unfinished', 'content' => '<p>Soon.</p>', 'is_draft' => true], null);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('latestThreads', fn ($rows) => collect($rows)->pluck('title')->all() === ['Connections']
            && $rows[0]['by'] === $character->name && $rows[0]['forum'] === 'Greater Moscow')
        ->where('latestWiki', fn ($rows) => collect($rows)->pluck('title')->all() === ['Hades'] && $rows[0]['isNew'] === true)
        ->where('inChat', null));

    $this->actingAs(User::factory()->create())->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('latestThreads', fn ($rows) => collect($rows)->pluck('title')->sort()->values()->all() === ['Connections', 'Members talk'])
        ->where('inChat', 0));
});

test('signed-in members see how many are in chat, as a count', function () {
    $channel = DB::table('chat_channels')->value('id');
    $chatter = User::factory()->create(['hide_online' => true]);
    DB::table('chat_presences')->insert(['channel_id' => $channel, 'user_id' => $chatter->id, 'character_id' => null, 'joined_at' => now(), 'last_seen_at' => now()]);

    expect(app(HomeFeed::class)->inChat(User::factory()->create()))->toBe(1)
        ->and(app(HomeFeed::class)->inChat(null))->toBeNull();
});

test('the home page’s words and background come from the home site page', function () {
    $home = WikiPage::query()->site()->where('slug', 'home')->firstOrFail();
    app(PageWriter::class)->save($home, [
        'summary' => 'Gods walk Moscow again.',
        'content' => '<div data-type="cover" data-position="50% 40%"><img src="/storage/uploads/moscow.jpg" alt="Moscow at night"></div><p>Unused.</p>',
    ], null);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('intro', 'Gods walk Moscow again.')
        ->where('cover.src', '/storage/uploads/moscow.jpg'));
});

test('admins choose the Current Events forum in site settings', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $forum = Forum::factory()->create(['name' => 'In-world news']);

    $this->actingAs($admin)->get('/admin/settings')->assertInertia(fn (Assert $page) => $page
        ->where('settings.current_events_forum', 9)
        ->where('forums', fn ($list) => collect($list)->pluck('name')->contains('In-world news')));

    $this->actingAs($admin)->put('/admin/settings', [
        'game_year' => 2047, 'appearance' => 'dark', 'timezone' => 'UTC', 'current_events_forum' => $forum->id,
    ])->assertRedirect('/admin/settings');

    expect(app(SiteSettings::class)->currentEventsForumId())->toBe($forum->id);
});
