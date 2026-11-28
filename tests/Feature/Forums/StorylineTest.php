<?php

use App\Forums\PostWriter;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function sceneBy(User $user, string $subject, ?Forum $forum = null): Thread
{
    return app(PostWriter::class)->startThread($user, $forum ?? Forum::factory()->create(), $subject, 'Opening', null);
}

test('starting a thread can say it follows another; both threads show the link', function () {
    $writer = User::factory()->create();
    $first = sceneBy($writer, 'Chapter one');
    $forum = Forum::factory()->create();

    $this->actingAs($writer)->post("/forums/{$forum->id}/threads", [
        'subject' => 'Chapter two', 'message' => 'Onwards', 'identity' => 'account', 'follows' => $first->id, 'scene_closed' => true,
    ])->assertRedirect();

    $second = Thread::where('subject', 'Chapter two')->firstOrFail();
    expect($second->is_scene_closed)->toBeTrue();

    $this->actingAs(User::factory()->create())->get($second->url())
        ->assertInertia(fn ($page) => $page->where('thread.links.follows.0.subject', 'Chapter one')->where('thread.canEditStory', false));
    $this->get($first->url())
        ->assertInertia(fn ($page) => $page->where('thread.links.continuedIn.0.subject', 'Chapter two'));
});

test('a thread can come before another, and several links are allowed', function () {
    $writer = User::factory()->create();
    $thread = sceneBy($writer, 'Middle');
    $before = sceneBy($writer, 'Before');
    $after = sceneBy($writer, 'After');
    $branch = sceneBy($writer, 'Branch');

    $this->actingAs($writer)->post("/forums/t/{$thread->id}/links", ['thread' => $before->id, 'direction' => 'follows'])->assertRedirect();
    $this->actingAs($writer)->post("/forums/t/{$thread->id}/links", ['thread' => $after->id, 'direction' => 'precedes'])->assertRedirect();
    $this->actingAs($writer)->post("/forums/t/{$thread->id}/links", ['thread' => $branch->id, 'direction' => 'precedes'])->assertRedirect();

    $this->actingAs($writer)->get($thread->url())
        ->assertInertia(fn ($page) => $page->has('thread.links.follows', 1)->has('thread.links.continuedIn', 2));
});

test('only the starter or a moderator edits links and tags', function () {
    $starter = User::factory()->create();
    $thread = sceneBy($starter, 'Scene');
    $other = sceneBy(User::factory()->create(), 'Other');
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->put("/forums/t/{$thread->id}/tags", ['complete' => true, 'closed' => false])->assertForbidden();
    $this->actingAs($stranger)->post("/forums/t/{$thread->id}/links", ['thread' => $other->id, 'direction' => 'follows'])->assertForbidden();

    $this->actingAs($starter)->put("/forums/t/{$thread->id}/tags", ['complete' => true, 'closed' => true])->assertRedirect();
    expect($thread->fresh()->is_complete)->toBeTrue()->and($thread->fresh()->is_scene_closed)->toBeTrue();

    $this->actingAs(User::factory()->staff()->create())->put("/forums/t/{$thread->id}/tags", ['complete' => false, 'closed' => true])->assertRedirect();
    expect($thread->fresh()->is_complete)->toBeFalse();
});

test('tags are labels, not locks: people can still reply', function () {
    $starter = User::factory()->create();
    $thread = sceneBy($starter, 'Scene');
    $thread->forceFill(['is_complete' => true, 'is_scene_closed' => true])->save();

    $this->actingAs(User::factory()->create())->post("/forums/t/{$thread->id}/reply", ['message' => 'Still here', 'identity' => 'account'])
        ->assertRedirect();
    expect($thread->fresh()->replies)->toBe(1);
});

test('links to threads a reader cannot see are not shown, and cannot be made', function () {
    $group = Group::factory()->create();
    $insider = User::factory()->create();
    $insider->groups()->attach($group->id);
    $secret = sceneBy($insider, 'Secret', Forum::factory()->privateTo($group)->create());
    $public = sceneBy($insider, 'Public');
    $this->actingAs($insider)->post("/forums/t/{$public->id}/links", ['thread' => $secret->id, 'direction' => 'precedes'])->assertRedirect();

    $this->actingAs(User::factory()->create())->get($public->url())
        ->assertInertia(fn ($page) => $page->has('thread.links.continuedIn', 0));

    $outsider = User::factory()->create();
    $own = sceneBy($outsider, 'Mine');
    $this->actingAs($outsider)->post("/forums/t/{$own->id}/links", ['thread' => $secret->id, 'direction' => 'follows'])
        ->assertSessionHasErrors('thread');
});

test('either end can remove a link', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $first = sceneBy($a, 'First');
    $second = sceneBy($b, 'Second');
    $this->actingAs($b)->post("/forums/t/{$second->id}/links", ['thread' => $first->id, 'direction' => 'follows']);
    $link = DB::table('thread_links')->value('id');

    $this->actingAs(User::factory()->create())->delete("/forums/links/{$link}")->assertForbidden();
    $this->actingAs($a)->delete("/forums/links/{$link}")->assertRedirect();

    expect(DB::table('thread_links')->count())->toBe(0);
});

test('forum lists show the tags and filter by them', function () {
    $user = User::factory()->create();
    $forum = Forum::factory()->create();
    sceneBy($user, 'Open scene', $forum);
    sceneBy($user, 'Done scene', $forum)->forceFill(['is_complete' => true])->save();
    sceneBy($user, 'Full scene', $forum)->forceFill(['is_scene_closed' => true])->save();

    $subjects = fn (string $query) => collect($this->get($forum->url().$query)->inertiaProps('threads'))->pluck('subject')->sort()->values()->all();

    expect($subjects(''))->toHaveCount(3)
        ->and($subjects('?tag=complete'))->toBe(['Done scene'])
        ->and($subjects('?tag=closed'))->toBe(['Full scene'])
        ->and($subjects('?tag=open'))->toBe(['Open scene']);

    $this->get($forum->url())->assertInertia(fn ($page) => $page->where('threads', fn ($rows) => collect($rows)->firstWhere('subject', 'Done scene')['isComplete'] === true));
});

test('the thread picker finds visible threads by title or address', function () {
    $user = User::factory()->create();
    $thread = sceneBy($user, 'The Last King of Erebos');
    $group = Group::factory()->create();
    sceneBy(User::factory()->create(), 'The Last Secret', Forum::factory()->privateTo($group)->create());

    $this->actingAs($user)->getJson('/forums/threads/lookup?q=last')
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.subject', 'The Last King of Erebos');
    $this->actingAs($user)->getJson('/forums/threads/lookup?q='.urlencode("http://site/forums/t/{$thread->id}/x"))
        ->assertJsonPath('results.0.id', $thread->id);
});
