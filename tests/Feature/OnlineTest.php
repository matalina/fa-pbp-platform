<?php

use App\Forums\PostWriter;
use App\Models\Forum;
use App\Models\Group;
use App\Models\User;
use App\Online\OnlineTracker;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => Cache::flush());

const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';

/** Signs the test client out without the Logout event (as if they just left). */
function leaveQuietly(): void
{
    app('auth')->forgetGuards();
    test()->flushSession();
}

test('members, guests and bots are counted for the footer', function () {
    $this->actingAs(User::factory()->create())->get('/forums')->assertOk();
    leaveQuietly();
    $this->withHeader('User-Agent', BROWSER)->get('/forums')->assertOk();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->get('/forums')->assertOk();

    expect(DB::table('online_visitors')->pluck('kind')->sort()->values()->all())->toBe(['bot', 'guest', 'member'])
        ->and(DB::table('online_visitors')->where('kind', 'bot')->value('bot_name'))->toBe('Googlebot');

    Cache::forget('online-summary');
    $this->withHeader('User-Agent', BROWSER)->get('/forums')
        ->assertInertia(fn ($page) => $page->where('online', ['members' => 1, 'guests' => 1, 'bots' => 1, 'names' => null]));
});

test('one browser counts as one guest, whatever its cookies', function () {
    foreach (range(1, 4) as $i) {
        $this->flushSession();
        $this->withHeader('User-Agent', BROWSER)->get('/forums')->assertOk();
    }

    expect(DB::table('online_visitors')->where('kind', 'guest')->count())->toBe(1);
});

test('scripts, unknown crawlers and requests with no identification are bots, not guests', function () {
    $this->withHeader('User-Agent', 'curl/8.5.0')->get('/forums')->assertOk();
    $this->withHeader('User-Agent', 'SomeNewCrawler/1.0 (+https://example.com/bot)')->get('/forums')->assertOk();
    $this->withHeader('User-Agent', '')->get('/forums')->assertOk();

    expect(DB::table('online_visitors')->where('kind', 'guest')->count())->toBe(0)
        ->and(DB::table('online_visitors')->where('kind', 'bot')->pluck('bot_name')->unique()->all())->toBe([OnlineTracker::OTHER_BOT]);
});

test('signing in turns the guest into a member, and signing out leaves the list', function () {
    $user = User::factory()->create(['password' => 'secret-password-1']);
    $this->withHeader('User-Agent', BROWSER)->get('/login')->assertOk();
    expect(DB::table('online_visitors')->where('kind', 'guest')->count())->toBe(1);

    $this->withHeader('User-Agent', BROWSER)->post('/login', ['login' => $user->email, 'password' => 'secret-password-1']);
    $this->assertAuthenticatedAs($user);
    $this->withHeader('User-Agent', BROWSER)->get('/forums')->assertOk();

    expect(DB::table('online_visitors')->pluck('kind')->all())->toBe(['member']);

    $this->withHeader('User-Agent', BROWSER)->post('/logout');
    expect(DB::table('online_visitors')->where('kind', 'member')->count())->toBe(0);
});

test('signed-in members see who is online by name in the footer; hidden ones only to staff', function () {
    $alice = User::factory()->create(['name' => 'Alice']);
    $shy = User::factory()->create(['name' => 'Shy', 'hide_online' => true]);
    $this->actingAs($alice)->get('/forums');
    $this->actingAs($shy)->get('/forums');
    Cache::forget('online-summary');

    $viewer = User::factory()->create(['name' => 'Viewer']);
    $this->actingAs($viewer)->get('/forums')->assertInertia(fn ($page) => $page
        ->where('online.members', 3)
        ->where('online.names', fn ($names) => collect($names)->pluck('name')->sort()->values()->all() === ['Alice', 'Viewer']));

    $this->actingAs(User::factory()->staff()->create(['name' => 'Staffer']))->get('/forums')->assertInertia(fn ($page) => $page
        ->where('online.names', fn ($names) => collect($names)->contains(fn ($n) => $n['name'] === 'Shy' && $n['hidden'] === true)));

    leaveQuietly();
    $this->get('/forums')->assertInertia(fn ($page) => $page->where('online.names', null));
});

test('background requests do not count as page views', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/notifications/recent')->assertOk();

    expect(DB::table('online_visitors')->count())->toBe(0);
});

test('the full list is for signed-in members and shows where people are', function () {
    $forum = Forum::factory()->create(['name' => 'Red Square']);
    $reader = User::factory()->create(['name' => 'Reader']);
    $this->actingAs($reader)->get($forum->url())->assertOk();

    leaveQuietly();
    $this->get('/online')->assertRedirect('/login');

    $this->actingAs(User::factory()->create())->get('/online')
        ->assertInertia(fn ($page) => $page->component('online/Index')
            ->where('members.0.name', 'Reader')
            ->where('members.0.where', 'Viewing Red Square'));
});

test('a page in a private area shows as a private area to people who cannot see it', function () {
    $group = Group::factory()->create();
    $forum = Forum::factory()->privateTo($group)->create(['name' => 'Secret Room']);
    $insider = User::factory()->create(['name' => 'Insider']);
    $insider->groups()->attach($group->id);
    $thread = app(PostWriter::class)->startThread($insider, $forum, 'Hidden plot', 'x', null);

    $this->actingAs($insider)->get($thread->url())->assertOk();

    $this->actingAs(User::factory()->create())->get('/online')
        ->assertInertia(fn ($page) => $page->where('members.0.where', 'Viewing a private area')->where('members.0.whereUrl', null));

    $friend = User::factory()->create();
    $friend->groups()->attach($group->id);
    $this->actingAs($friend)->get('/online')
        ->assertInertia(fn ($page) => $page->where('members', fn ($rows) => collect($rows)->contains('where', 'Reading Hidden plot')));
});

test('invisible members are hidden from others but staff still see them', function () {
    $shy = User::factory()->create(['name' => 'Shy']);
    $this->actingAs($shy)->put('/settings/online', ['hide_online' => true])->assertRedirect();
    $this->actingAs($shy)->get('/forums')->assertOk();

    $this->actingAs(User::factory()->create())->get('/online')
        ->assertInertia(fn ($page) => $page->where('members', fn ($rows) => collect($rows)->doesntContain('name', 'Shy'))
            ->where('hiddenMembers', 1));

    $this->actingAs(User::factory()->staff()->create())->get('/online')
        ->assertInertia(fn ($page) => $page->where('members', fn ($rows) => collect($rows)->contains(fn ($row) => $row['name'] === 'Shy' && $row['hidden'] === true)));
});

test('staff edit the bot list; other members cannot', function () {
    $this->actingAs(User::factory()->create())->get('/staff/bots')->assertForbidden();

    $staff = User::factory()->staff()->create();
    $this->actingAs($staff)->get('/staff/bots')->assertOk();
    $this->actingAs($staff)->put('/staff/bots', ['bots' => "Friendly Crawler | FriendlyBot\nGooglebot | googlebot"])->assertRedirect();

    expect(app(SiteSettings::class)->get('online_bots'))->toBe([
        ['name' => 'Friendly Crawler', 'match' => 'friendlybot'],
        ['name' => 'Googlebot', 'match' => 'googlebot'],
    ])->and(app(OnlineTracker::class)->botName('Mozilla/5.0 FriendlyBot/1.0'))->toBe('Friendly Crawler');
});

test('the most-online record is kept', function () {
    $this->actingAs(User::factory()->create())->get('/forums');
    leaveQuietly();
    $this->get('/forums');
    Cache::forget('online-summary');
    $this->get('/');

    expect(app(SiteSettings::class)->get('online_record')['count'])->toBe(2);
});

test('old rows are pruned', function () {
    DB::table('online_visitors')->insert(['visitor_key' => 'guest:old', 'kind' => 'guest', 'path' => '/', 'last_seen_at' => now()->subDays(2)]);

    expect(app(OnlineTracker::class)->prune())->toBe(1);
});
