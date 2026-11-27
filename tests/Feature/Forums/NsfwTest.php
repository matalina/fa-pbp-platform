<?php

use App\Forums\PostWriter;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function adult(): User
{
    return User::factory()->create(['birthdate' => now()->subYears(30)]);
}

function minor(): User
{
    return User::factory()->create(['birthdate' => now()->subYears(15)]);
}

test('NSFW threads are hidden from under-18s, members without a birthdate and visitors', function () {
    $forum = Forum::factory()->create();
    $thread = app(PostWriter::class)->startThread(adult(), $forum, 'After dark', 'x', null, ['nsfw' => true]);
    app(PostWriter::class)->startThread(adult(), $forum, 'Daylight', 'x', null);

    expect($thread->is_nsfw)->toBeTrue()->and(Post::where('thread_id', $thread->id)->sole()->is_nsfw)->toBeFalse();

    foreach ([null, minor(), User::factory()->create(['birthdate' => null])] as $reader) {
        $as = $reader ? $this->actingAs($reader) : $this;

        $as->get($thread->url())->assertNotFound();
        $as->get($forum->url())->assertInertia(fn (Assert $page) => $page->has('threads', 1)->where('threads.0.subject', 'Daylight'));
        $as->get('/forums/today')->assertInertia(fn (Assert $page) => $page->has('threads', 1));
        $as->get('/forums')->assertInertia(fn (Assert $page) => $page->where('categories.0.forums.0.lastPost.threadTitle', 'Daylight'));
    }

    $this->actingAs(adult())->get($thread->url())->assertOk();
    $this->actingAs(adult())->get($forum->url())->assertInertia(fn (Assert $page) => $page->has('threads', 2));
});

test('in a thread that is not NSFW, NSFW posts are replaced by a notice for under-18s', function () {
    $author = adult();
    $thread = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', 'Opening', null);
    $nsfw = app(PostWriter::class)->reply($author, $thread, 'Explicit words', null, ['nsfw' => true]);

    $this->actingAs(minor())->get($thread->url())
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.0.hidden', false)
            ->where('posts.1', ['id' => $nsfw->id, 'number' => 2, 'url' => $nsfw->url(), 'hidden' => true]))
        ->assertDontSee('Explicit words');

    $this->actingAs(adult())->get($thread->url())
        ->assertInertia(fn (Assert $page) => $page->where('posts.1.hidden', false)->where('posts.1.isNsfw', true));
});

test('quotes of an NSFW post are hidden the same way', function () {
    $author = adult();
    $thread = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', 'Opening', null);
    $nsfw = app(PostWriter::class)->reply($author, $thread, 'Explicit words', null, ['nsfw' => true]);
    app(PostWriter::class)->reply($author, $thread, "[quote='Someone' pid='{$nsfw->id}']Explicit words[/quote]Agreed.", null);

    $this->actingAs(minor())->get($thread->url())
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.2.html', fn (string $html) => str_contains($html, 'This post is marked NSFW')
                && ! str_contains($html, 'Explicit words') && str_contains($html, 'Agreed.'))
            ->where('posts.2.source', 'Agreed.'));

    $this->actingAs(adult())->get($thread->url())
        ->assertInertia(fn (Assert $page) => $page->where('posts.2.html', fn (string $html) => str_contains($html, 'Explicit words')));
});

test('the author or a moderator can toggle the flags at any time', function () {
    $author = adult();
    $thread = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', 'Opening', null);
    $post = Post::sole();
    $moderator = User::factory()->withTwoFactor()->create();
    $moderator->groups()->attach(Group::staff());

    $this->actingAs($author)->patch("/forums/t/{$thread->id}/nsfw", ['nsfw' => true])->assertRedirect();
    expect($thread->fresh()->is_nsfw)->toBeTrue();

    $this->actingAs($moderator)->patch("/forums/p/{$post->id}/nsfw", ['nsfw' => true])->assertRedirect();
    expect($post->fresh()->is_nsfw)->toBeTrue();

    $this->actingAs(adult())->patch("/forums/t/{$thread->id}/nsfw", ['nsfw' => false])->assertForbidden();
    expect($thread->fresh()->is_nsfw)->toBeTrue();
});

test('the reply form can mark a post NSFW', function () {
    $user = adult();
    $thread = app(PostWriter::class)->startThread($user, Forum::factory()->create(), 'Scene', 'Opening', null);

    $this->actingAs($user)->post("/forums/t/{$thread->id}/reply", ['message' => 'x', 'identity' => 'account', 'nsfw' => true]);

    expect(Post::latest('id')->first()->is_nsfw)->toBeTrue();
});
