<?php

use App\Enums\ForumKind;
use App\Models\Character;
use App\Models\Forum;
use App\Models\ImportMatch;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('old MyBB forum addresses redirect for good to their new pages', function (string $old, string $new) {
    $this->get($old)->assertRedirect($new)->assertStatus(301);
})->with([
    ['/forums/thread-1300.html', '/forums/t/1300'],
    ['/forums/thread-1300-post-4521.html', '/forums/p/4521'],
    ['/forums/thread-1300-page-3.html', '/forums/t/1300?page=3'],
    ['/forums/forum-12.html', '/forums/12'],
    ['/forums/showthread.php?tid=1300', '/forums/t/1300'],
    ['/forums/showthread.php?pid=4521', '/forums/p/4521'],
    ['/forums/forumdisplay.php?fid=12', '/forums/12'],
    ['/forums/member.php?uid=42', '/characters/42'],
    ['/forums/user-42.html', '/characters/42'],
]);

test('an old forum address nothing maps to is a 404', function () {
    $this->get('/forums/calendar.php')->assertNotFound();
});

test('old story addresses go to the Story and to a character’s story', function () {
    $character = Character::factory()->create(['first_name' => 'Aria', 'last_name' => 'Example', 'name' => 'Aria Example', 'alias_name' => 'Aria', 'alias_key' => Character::keyFor('Aria')]);

    $this->get('/the-story/forward')->assertRedirect('/story');
    $this->get('/the-story/reverse')->assertRedirect('/story?order=reverse');
    $this->get('/pages/the-story/aria/forward')->assertRedirect($character->url().'?tab=story');
    $this->get('/the-story/aria-example/reverse')->assertRedirect($character->url().'?tab=story&order=reverse');
    $this->get('/the-story/nobody-here/forward')->assertNotFound();
});

test('old main site pages that moved redirect, and the rest are 404s', function () {
    $this->get('/site-rules')->assertRedirect('/rules');
    $this->get('/ages')->assertRedirect('/wiki/ages');
    $this->get('/wiki-all')->assertRedirect();
    $this->get('/contact')->assertRedirect('/contact-staff');
    $this->get('/mythos/oni')->assertRedirect('/wiki/oni');
    $this->get('/no-such-page')->assertNotFound();
});

test('the Story lists IC threads in the order they began, without private or OOC ones', function () {
    $ic = Forum::factory()->ic()->create();
    $ooc = Forum::factory()->create(['kind' => ForumKind::Ooc]);
    $older = Thread::factory()->create(['forum_id' => $ic->id, 'subject' => 'First scene', 'created_at' => now()->subYear()]);
    $newer = Thread::factory()->create(['forum_id' => $ic->id, 'subject' => 'Second scene', 'created_at' => now()]);
    Thread::factory()->create(['forum_id' => $ooc->id, 'subject' => 'Chatter']);

    $this->get('/story')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('site/Story')
        ->has('threads', 2)
        ->where('threads.0.subject', 'First scene'));

    $this->get('/story?order=reverse')->assertInertia(fn (Assert $page) => $page->where('threads.0.subject', 'Second scene'));
});

test('the switch-day review shows what is left on each tab, and the links the import couldn’t map', function () {
    Storage::fake('local');
    Storage::disk('local')->put('import/forums-20261128-120000.json', json_encode([
        'unmapped_links' => ['old forum (before MyBB): w11.zetaboards.com/x/N/' => ['count' => 12, 'examples' => [5, 7]]],
    ]));
    DB::table('import_fetches')->insert(['url_hash' => sha1('https://gone.example/a.jpg'), 'url' => 'https://gone.example/a.jpg', 'status' => 'failed', 'error' => 'HTTP 404', 'tried_at' => now()]);
    ImportMatch::query()->create(['kind' => ImportMatch::PAST_LIFE, 'source_key' => '9', 'source_label' => 'Jole', 'status' => ImportMatch::SUGGESTED]);
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->get('/staff/import-review/links')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/ImportLinks')
            ->where('review.characters', 1)
            ->where('review.files', 1)
            ->where('links.0.patterns.0.count', 12)
            ->where('files.0.error', 'HTTP 404'));

    $this->actingAs($staff)->get('/staff/import-review')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('review.characters', 1));
    $this->actingAs($staff)->get('/staff/import-review/characters')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('review.characters', 1));

    $this->actingAs(User::factory()->create())->get('/staff/import-review/links')->assertForbidden();
});

test('a reply to an old post link works once its post exists', function () {
    $thread = Thread::factory()->create();
    $post = Post::factory()->create(['thread_id' => $thread->id]);

    $this->get("/forums/thread-{$thread->id}-post-{$post->id}.html")->assertRedirect("/forums/p/{$post->id}");
});
