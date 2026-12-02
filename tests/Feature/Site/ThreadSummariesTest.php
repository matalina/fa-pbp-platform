<?php

use App\Characters\SummaryNames;
use App\Enums\CharacterStatus;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\ThreadSummary;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Writes a summary file the way fa-chronicle does, into a temp folder.
 *
 * @param  array<string, mixed>  $overrides
 */
function summaryFile(string $dir, int $tid, array $overrides = []): void
{
    $data = array_replace([
        'tid' => $tid,
        'prompt_version' => 2,
        'model' => 'haiku',
        'generated_at' => '2026-12-02T12:16:53.461Z',
        'posts' => [['n' => 1, 'pid' => 501], ['n' => 2, 'pid' => 502]],
        'cast' => [['uid' => 53, 'account' => 'Jaxen Marveet', 'main' => ['Jaxen Marveet'], 'ppcs' => []]],
        'aliases' => [['name' => 'Adam', 'also_called' => ['Methos', 'Adam Turner']]],
        'events' => [
            ['event' => 'The show opens with a parody.', 'posts' => [1]],
            ['event' => 'Raffe collapses.', 'posts' => [2]],
        ],
        'beats' => [
            ['n' => 1, 'beat' => 'Jaxen performs.', 'written_as' => ['Jaxen'], 'present' => ['Adam'], 'mentioned' => ['Brandon']],
            ['n' => 2, 'beat' => 'Raffe collapses.', 'written_as' => ['Raffe'], 'present' => [], 'mentioned' => []],
        ],
        'mentioned_characters' => [['name' => 'Brandon', 'context' => 'Parodied.']],
    ], $overrides);

    file_put_contents("{$dir}/thread-{$tid}.json", json_encode($data));
}

function summaryDir(): string
{
    $dir = sys_get_temp_dir().'/fa-summaries-'.uniqid();
    mkdir($dir);

    return $dir;
}

test('the import loads summaries and links the characters they name', function () {
    $forum = Forum::factory()->ic()->create();
    Thread::factory()->for($forum)->create(['id' => 1006]);
    $jaxen = Character::factory()->create(['first_name' => 'Jaxen', 'last_name' => 'Marveet']);
    $adam = Character::factory()->create(['first_name' => 'Adam', 'last_name' => 'Turner']);
    $brandon = Character::factory()->create(['first_name' => 'Ascendancy', 'last_name' => null]);
    $brandon->forceFill(['alias_name' => 'Nikolai Brandon', 'alias_key' => 'nikolai brandon'])->save();
    // Two Raffes: too ambiguous to link.
    Character::factory()->create(['first_name' => 'Raffe', 'last_name' => 'One']);
    Character::factory()->create(['first_name' => 'Raffe', 'last_name' => 'Two']);

    $dir = summaryDir();
    summaryFile($dir, 1006);
    summaryFile($dir, 99999); // a thread the site doesn't have

    $this->artisan('fa:import-summaries', ['path' => $dir])
        ->expectsOutputToContain('Imported 1 summaries, linking 3 characters.')
        ->expectsOutputToContain("1 summaries are for threads this site doesn't have")
        ->assertSuccessful();

    $summary = ThreadSummary::findOrFail(1006);
    // Everyone on scene, in order, once each; unmatched names kept as names.
    expect($summary->people)->toBe([
        ['name' => 'Jaxen', 'character_id' => $jaxen->id],
        ['name' => 'Adam', 'character_id' => $adam->id],
        ['name' => 'Raffe', 'character_id' => null],
    ]);
    expect($summary->events[0])->toBe(['text' => 'The show opens with a parody.', 'pid' => 501])
        ->and($summary->beats[1]['pid'])->toBe(502);

    $links = DB::table('thread_summary_characters')->where('thread_id', 1006)->pluck('role', 'character_id');
    // Jaxen by the cast list, Adam by first name, "Brandon" by the only
    // character with that surname (in its alias). The two Raffes stay unlinked.
    expect($links->all())->toEqual([$jaxen->id => 'present', $adam->id => 'present', $brandon->id => 'mentioned']);

    // Running it again replaces, never duplicates.
    $this->artisan('fa:import-summaries', ['path' => $dir])->assertSuccessful();
    expect(DB::table('thread_summary_characters')->count())->toBe(3)
        ->and(ThreadSummary::count())->toBe(1);
});

test('the Story page shows each thread\'s characters and events, linking to their pages and posts', function () {
    $thread = Thread::factory()->for(Forum::factory()->ic())->create();
    Post::factory()->for($thread)->create();
    $public = Character::factory()->create(['first_name' => 'Jaxen', 'last_name' => 'Marveet']);
    $draft = Character::factory()->create(['first_name' => 'Secret', 'last_name' => 'Draft', 'status' => CharacterStatus::Draft]);
    ThreadSummary::create([
        'thread_id' => $thread->id, 'model' => 'haiku', 'prompt_version' => 2, 'beats' => [],
        'people' => [
            ['name' => 'Jaxen', 'character_id' => $public->id],
            ['name' => 'Secret', 'character_id' => $draft->id],
            ['name' => 'Mr Arrabat', 'character_id' => null],
        ],
        'events' => [['text' => 'They meet.', 'pid' => 77], ['text' => 'No post known.', 'pid' => null]],
    ]);

    $this->get('/story')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('site/Story')
        ->where('threads.0.people', [
            ['name' => 'Jaxen Marveet', 'url' => $public->url()],
            ['name' => 'Secret', 'url' => null], // a draft isn't linked or named in full
            ['name' => 'Mr Arrabat', 'url' => null],
        ])
        ->where('threads.0.summary', [
            ['text' => 'They meet.', 'url' => '/forums/p/77'],
            ['text' => 'No post known.', 'url' => null],
        ]));
});

test('a character\'s page lists threads it was in or mentioned in, only where the reader may look', function () {
    $character = Character::factory()->create();
    $forum = Forum::factory()->ic()->create();
    $hidden = Forum::factory()->membersOnly()->create();

    $posted = Thread::factory()->for($forum)->create(['subject' => 'Posted', 'created_at' => now()->subDays(3)]);
    Post::factory()->for($posted)->create(['character_id' => $character->id]);
    $appears = Thread::factory()->for($forum)->create(['subject' => 'Appears', 'created_at' => now()->subDays(2)]);
    $mentioned = Thread::factory()->for($forum)->create(['subject' => 'Mentioned', 'created_at' => now()->subDay()]);
    $secret = Thread::factory()->for($hidden)->create(['subject' => 'Secret']);

    foreach ([$posted, $appears, $mentioned, $secret] as $t) {
        ThreadSummary::create(['thread_id' => $t->id, 'model' => 'haiku', 'prompt_version' => 2, 'beats' => [],
            'events' => [['text' => "In {$t->subject}.", 'pid' => null]]]);
    }

    DB::table('thread_summary_characters')->insert([
        ['thread_id' => $posted->id, 'character_id' => $character->id, 'role' => 'present', 'name' => 'X'],
        ['thread_id' => $appears->id, 'character_id' => $character->id, 'role' => 'present', 'name' => 'X'],
        ['thread_id' => $mentioned->id, 'character_id' => $character->id, 'role' => 'mentioned', 'name' => 'X'],
        ['thread_id' => $secret->id, 'character_id' => $character->id, 'role' => 'mentioned', 'name' => 'X'],
    ]);

    $this->get($character->url().'?tab=story')->assertInertia(fn (Assert $p) => $p
        ->has('story', 1)
        ->where('story.0.summary.0.text', 'In Posted.')
        ->has('mentions', 2)
        ->where('mentions.0.subject', 'Appears')
        ->where('mentions.0.role', 'present')
        ->where('mentions.1.subject', 'Mentioned')
        ->where('mentions.1.role', 'mentioned'));
});

test('loose first-name and surname matches use only the name the summary itself gave', function () {
    $antonia = Character::factory()->create(['first_name' => 'Antonia', 'last_name' => 'Perez']);
    $carlyle = Character::factory()->create(['first_name' => 'John', 'last_name' => 'Carlyle']);
    $nolan = Character::factory()->create(['first_name' => 'Nolan', 'last_name' => 'Trace']);
    foreach (Character::factory()->count(2)->create() as $c) {
        $c->forceFill(['alias_name' => 'John Smith', 'alias_key' => 'john smith'])->save();
    }

    $names = new SummaryNames;

    expect($names->match('Gustavo', ['Gustavo Perez', 'Perez']))->toBeNull()
        ->and($names->match('John Smith', ['John', 'Mr. Smith']))->toBeNull() // shared alias, and "John" is loose
        ->and($names->match('Nicholas Trano', ['Nolan Trace']))->toBe($nolan->id) // a whole name counts
        ->and($names->match('Perez'))->toBe($antonia->id)
        ->and($names->match('John'))->toBe($carlyle->id);
});

test('forum description threads (stickies) stay off a character\'s Story lists', function () {
    $character = Character::factory()->create();
    $forum = Forum::factory()->ic()->create();
    $description = Thread::factory()->for($forum)->create(['subject' => 'Description', 'is_sticky' => true]);
    Post::factory()->for($description)->create(['character_id' => $character->id]);
    $scene = Thread::factory()->for($forum)->create(['subject' => 'A scene']);
    Post::factory()->for($scene)->create(['character_id' => $character->id]);
    $mentioned = Thread::factory()->for($forum)->create(['subject' => 'Rules', 'is_sticky' => true]);
    DB::table('thread_summary_characters')->insert(['thread_id' => $mentioned->id, 'character_id' => $character->id, 'role' => 'mentioned', 'name' => 'X']);

    $this->get($character->url().'?tab=story')->assertInertia(fn (Assert $p) => $p
        ->has('story', 1)
        ->where('story.0.subject', 'A scene')
        ->has('mentions', 0));
});
