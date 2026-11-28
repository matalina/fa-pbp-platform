<?php

use App\Forums\PostingIdentity;
use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function writer(): PostWriter
{
    return app(PostWriter::class);
}

test('a member starts a thread as a character and the counters follow', function () {
    $user = User::factory()->create();
    $character = Character::factory()->for($user, 'owner')->create();
    $forum = Forum::factory()->ic()->create();

    $this->actingAs($user)->post("/forums/{$forum->id}/threads", [
        'subject' => 'The Last King of Erebos',
        'message' => 'It begins.',
        'identity' => "character:{$character->id}",
    ])->assertRedirect();

    $thread = Thread::sole();
    $post = Post::sole();

    expect($thread->subject)->toBe('The Last King of Erebos')
        ->and($thread->character_id)->toBe($character->id)
        ->and($thread->first_post_id)->toBe($post->id)
        ->and($post->user_id)->toBe($user->id)
        ->and($post->character_id)->toBe($character->id)
        ->and($forum->fresh()->threads)->toBe(1)
        ->and($forum->fresh()->posts)->toBe(1);

    $this->actingAs($user)->post("/forums/t/{$thread->id}/reply", [
        'message' => 'A narrator speaks.',
        'identity' => 'account',
    ])->assertRedirect();

    $reply = Post::latest('id')->first();

    expect($reply->character_id)->toBeNull()
        ->and($reply->user_id)->toBe($user->id)
        ->and($thread->fresh()->replies)->toBe(1)
        ->and($thread->fresh()->last_post_id)->toBe($reply->id)
        ->and($forum->fresh()->posts)->toBe(2);
});

test('members can only post as their own approved characters or shared ones', function () {
    $user = User::factory()->create();
    $someoneElses = Character::factory()->create();
    $shared = Character::factory()->shared()->create();
    $forum = Forum::factory()->ic()->create();

    $this->actingAs($user)->post("/forums/{$forum->id}/threads", [
        'subject' => 'Nope', 'message' => 'x', 'identity' => "character:{$someoneElses->id}",
    ])->assertSessionHasErrors('identity');

    $this->actingAs($user)->post("/forums/{$forum->id}/threads", [
        'subject' => 'NPCs', 'message' => 'x', 'identity' => "character:{$shared->id}",
    ])->assertRedirect();

    // The login is always recorded, even for a shared character.
    expect(Post::sole()->user_id)->toBe($user->id)
        ->and(Post::sole()->character_id)->toBe($shared->id);
});

test('IC forums default to a character and OOC forums to the account', function () {
    $user = User::factory()->create();
    $character = Character::factory()->for($user, 'owner')->create();
    $identities = app(PostingIdentity::class);

    expect($identities->default($user, Forum::factory()->ic()->create()))->toBe("character:{$character->id}")
        ->and($identities->default($user, Forum::factory()->create()))->toBe('account');
});

test('pending accounts and visitors cannot post', function () {
    $forum = Forum::factory()->create();

    $this->post("/forums/{$forum->id}/threads", ['subject' => 'x', 'message' => 'x', 'identity' => 'account'])
        ->assertRedirect('/login');
    $this->actingAs(User::factory()->pending()->create())
        ->post("/forums/{$forum->id}/threads", ['subject' => 'x', 'message' => 'x', 'identity' => 'account'])
        ->assertStatus(403);
});

test('closed threads take no replies', function () {
    $user = User::factory()->create();
    $thread = writer()->startThread($user, Forum::factory()->create(), 'Old', 'x', null);
    $thread->forceFill(['is_closed' => true])->save();

    $this->actingAs($user)->post("/forums/t/{$thread->id}/reply", ['message' => 'x', 'identity' => 'account'])
        ->assertStatus(403);
});

test('members change who their own posts were made as, only to their own account or characters', function () {
    $user = User::factory()->create();
    $mine = Character::factory()->for($user, 'owner')->create();
    $shared = Character::factory()->shared()->create();
    $other = Character::factory()->create();
    $thread = writer()->startThread($user, Forum::factory()->ic()->create(), 'Wrong', 'x', null);
    $post = Post::sole();

    $this->actingAs($user)->patch("/forums/p/{$post->id}/identity", ['identity' => "character:{$mine->id}"])
        ->assertRedirect();
    expect($post->fresh()->character_id)->toBe($mine->id)
        ->and($thread->fresh()->character_id)->toBe($mine->id)
        ->and($thread->fresh()->last_poster_character_id)->toBe($mine->id);

    $this->actingAs($user)->patch("/forums/p/{$post->id}/identity", ['identity' => "character:{$other->id}"])
        ->assertSessionHasErrors('identity');
    $this->actingAs($user)->patch("/forums/p/{$post->id}/identity", ['identity' => "character:{$shared->id}"])
        ->assertSessionHasErrors('identity');

    // Nobody else can change it.
    $this->actingAs(User::factory()->create())
        ->patch("/forums/p/{$post->id}/identity", ['identity' => 'account'])
        ->assertStatus(403);
});

test('members edit their own posts, and the first post can rename the thread', function () {
    $user = User::factory()->create();
    $thread = writer()->startThread($user, Forum::factory()->create(), 'Tpyo', 'first', null);
    $post = Post::sole();

    $this->actingAs($user)->patch("/forums/p/{$post->id}", ['message' => 'fixed', 'subject' => 'Typo'])
        ->assertRedirect();

    expect($post->fresh()->message)->toBe('fixed')
        ->and($post->fresh()->edited_by)->toBe($user->id)
        ->and($thread->fresh()->subject)->toBe('Typo');

    $this->actingAs(User::factory()->create())->patch("/forums/p/{$post->id}", ['message' => 'mine now', 'subject' => 'x'])
        ->assertStatus(403);
});

test('past lives are only allowed in forums that allow them, as a character', function () {
    $user = User::factory()->create();
    $character = Character::factory()->for($user, 'owner')->create();
    $identities = app(PostingIdentity::class);
    $plain = Forum::factory()->ic()->create();
    $pastLives = Forum::factory()->ic()->create(['allows_past_lives' => true]);

    expect($identities->checkPastLife($plain, $character, null))->toBeNull()
        ->and(fn () => $identities->checkPastLife($plain, $character, 5))->toThrow(ValidationException::class, 'Past Lives forum')
        ->and(fn () => $identities->checkPastLife($pastLives, null, 5))->toThrow(ValidationException::class, 'Past Lives forum');

    $this->actingAs($user)->post("/forums/{$plain->id}/threads", [
        'subject' => 'x', 'message' => 'x', 'identity' => "character:{$character->id}", 'past_life_id' => 3,
    ])->assertSessionHasErrors('past_life_id');
});

test('the thread page shows posts with who posted them, and pages through them', function () {
    $user = User::factory()->create(['name' => 'ian']);
    $character = Character::factory()->for($user, 'owner')->create(['first_name' => 'Nox', 'last_name' => 'Durante']);
    $thread = writer()->startThread($user, Forum::factory()->ic()->create(), 'Scene', 'Hello', $character);

    foreach (range(1, 21) as $n) {
        writer()->reply($user, $thread, "Reply {$n}", null);
    }

    $this->get($thread->url())
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('forums/Thread')
            ->has('posts', 20)
            ->where('posts.0.author.name', 'Nox Durante')
            ->where('posts.0.author.subtitle', 'Character of ian')
            ->where('posts.1.author.name', 'ian')
            ->where('pagination.last', 2)
            ->where('reply', null));

    $last = Post::latest('id')->first();
    $this->get("/forums/p/{$last->id}")->assertRedirect($thread->url()."?page=2#pid{$last->id}");
    expect($thread->fresh()->views)->toBe(1);
});

test('unread tracking marks threads read when viewed, and Mark all read clears the rest', function () {
    $author = User::factory()->create();
    $reader = User::factory()->create(['created_at' => now()->subDay()]);
    $forum = Forum::factory()->create();
    $this->travel(1)->minutes();
    $thread = writer()->startThread($author, $forum, 'News', 'x', null);
    $other = writer()->startThread($author, $forum, 'More', 'x', null);

    $this->actingAs($reader)->get($forum->url())
        ->assertInertia(fn (Assert $page) => $page->where('threads.0.unread', true)->where('threads.1.unread', true));

    $this->actingAs($reader)->get('/forums')
        ->assertInertia(fn (Assert $page) => $page->where('categories.0.forums.0.unread', true));

    $this->actingAs($reader)->get($thread->url());
    $this->actingAs($reader)->get($forum->url())
        ->assertInertia(fn (Assert $page) => $page
            ->where('threads', fn ($threads) => collect($threads)->firstWhere('id', $thread->id)['unread'] === false
                && collect($threads)->firstWhere('id', $other->id)['unread'] === true));

    $this->actingAs($reader)->post('/forums/read')->assertRedirect();
    $this->actingAs($reader)->get('/forums')
        ->assertInertia(fn (Assert $page) => $page->where('categories.0.forums.0.unread', false));

    // A new reply makes it unread again, and "first unread" jumps to it.
    $this->travel(1)->minutes();
    $reply = writer()->reply($author, $thread, 'Later', null);
    $this->actingAs($reader)->get("/forums/t/{$thread->id}/new")
        ->assertRedirect($thread->url()."#pid{$reply->id}");
});

test('New posts lists threads since the last visit and Today’s posts the last day', function () {
    $author = User::factory()->create();
    $reader = User::factory()->create(['created_at' => now()->subWeek()]);
    $forum = Forum::factory()->create();
    $old = writer()->startThread($author, $forum, 'Old', 'x', null);
    $old->forceFill(['last_post_at' => now()->subDays(3)])->save();
    $reader->forceFill(['last_visit_at' => now()->subDay(), 'last_active_at' => now()])->save();
    writer()->startThread($author, $forum, 'Fresh', 'x', null);

    $this->actingAs($reader)->get('/forums/new')
        ->assertInertia(fn (Assert $page) => $page->component('forums/ThreadList')
            ->has('threads', 1)->where('threads.0.subject', 'Fresh'));

    $this->get('/forums/today')
        ->assertInertia(fn (Assert $page) => $page->has('threads', 1)->where('threads.0.forum.id', $forum->id));
});

test('New posts and private forums: only threads the member can see', function () {
    $author = User::factory()->create();
    $reader = User::factory()->create();
    $hidden = Forum::factory()->privateTo(Group::factory()->create())->create();
    writer()->startThread($author, $hidden, 'Secret', 'x', null);

    $this->get('/forums/today')->assertInertia(fn (Assert $page) => $page->has('threads', 0));
});

test('a new visit starts after 15 minutes away', function () {
    // Frozen, so the request can't land in the next second.
    $this->freezeSecond();
    $user = User::factory()->create(['last_active_at' => now()->subHour(), 'last_visit_at' => now()->subDays(2)]);

    $this->actingAs($user)->get('/forums');

    expect($user->fresh()->last_visit_at->timestamp)->toBe(now()->subHour()->timestamp)
        ->and($user->fresh()->last_active_at->timestamp)->toBe(now()->timestamp);
});

test('a last-active time in the future doesn’t stop visits being tracked', function () {
    // Frozen, so the request can't land in the next second.
    $this->freezeSecond();
    $user = User::factory()->create(['last_active_at' => now()->addHours(6), 'last_visit_at' => now()->subYears(10), 'forums_read_at' => now()->subHour()]);

    $this->actingAs($user)->get('/forums');

    expect($user->fresh()->last_active_at->timestamp)->toBe(now()->timestamp)
        ->and($user->fresh()->last_visit_at->timestamp)->toBe(now()->subHour()->timestamp);
});

test('New posts never reaches back before everything was marked read', function () {
    $author = User::factory()->create();
    $reader = User::factory()->create(['created_at' => now()->subYears(10), 'forums_read_at' => now()->subHour()]);
    $old = writer()->startThread($author, Forum::factory()->create(), 'Old news', 'x', null);
    $old->forceFill(['last_post_at' => now()->subDays(2)])->save();
    writer()->startThread($author, Forum::factory()->create(), 'Fresh', 'x', null);
    $reader->forceFill(['last_visit_at' => now()->subYears(10), 'last_active_at' => now()])->save();

    $this->actingAs($reader)->get('/forums/new')
        ->assertInertia(fn (Assert $page) => $page->has('threads', 1)->where('threads.0.subject', 'Fresh'));
});
