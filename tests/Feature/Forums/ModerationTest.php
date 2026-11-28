<?php

use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\ModerationEntry;
use App\Models\Post;
use App\Models\PostRevision;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A thread with an opening post and two replies, by one author.
 *
 * @return array{0: Thread, 1: User, 2: array<int, Post>}
 */
function threadWithReplies(?Forum $forum = null): array
{
    $author = User::factory()->create();
    $writer = app(PostWriter::class);
    $thread = $writer->startThread($author, $forum ?? Forum::factory()->create(), 'A scene', 'Opening post', null);
    $replies = [
        $writer->reply($author, $thread, 'First reply', null),
        $writer->reply($author, $thread, 'Second reply', null),
    ];

    return [$thread->refresh(), $author, $replies];
}

function groupModerating(Forum $forum): User
{
    $group = Group::factory()->create();
    DB::table('forum_moderators')->insert(['forum_id' => $forum->id, 'group_id' => $group->id]);
    $mod = User::factory()->create();
    $group->members()->attach($mod);

    return $mod;
}

test('moderators edit a post with a reason; the earlier version and reason are public', function () {
    [$thread, , [$reply]] = threadWithReplies();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->patch("/forums/p/{$reply->id}/moderate", ['message' => 'Tidied reply'])
        ->assertSessionHasErrors('reason');
    $this->actingAs($staff)->patch("/forums/p/{$reply->id}/moderate", ['message' => 'Tidied reply', 'reason' => 'Removed a real name'])
        ->assertRedirect();

    $reply->refresh();
    expect($reply->message)->toBe('Tidied reply')
        ->and($reply->edit_reason)->toBe('Removed a real name')
        ->and($reply->edited_by_moderator)->toBeTrue()
        ->and(PostRevision::where('post_id', $reply->id)->value('message'))->toBe('First reply')
        ->and(ModerationEntry::where('action', 'post.edit')->value('reason'))->toBe('Removed a real name');

    auth()->logout();
    $this->get($thread->url())->assertInertia(fn (Assert $page) => $page
        ->where('posts.1.edit.reason', 'Removed a real name')
        ->where('posts.1.edit.byModerator', true)
        ->where('posts.1.edit.historyUrl', "/forums/p/{$reply->id}/history"));
    $this->get("/forums/p/{$reply->id}/history")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('forums/PostHistory')
        ->has('revisions', 1)
        ->where('revisions.0.reason', 'Removed a real name'));
});

test('members’ own edits keep earlier versions too', function () {
    [, $author, [$reply]] = threadWithReplies();

    $this->actingAs($author)->patch("/forums/p/{$reply->id}", ['message' => 'Fixed a typo'])->assertRedirect();

    expect(PostRevision::where('post_id', $reply->id)->first())
        ->message->toBe('First reply')->by_moderator->toBeFalse();
});

test('hidden posts disappear for readers but stay, marked, for moderators', function () {
    [$thread, , [$reply]] = threadWithReplies();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post("/forums/p/{$reply->id}/hide", ['reason' => 'Spoilers'])->assertRedirect();

    expect($reply->refresh()->visible)->toBe(Post::HIDDEN)
        ->and($thread->refresh()->replies)->toBe(1);

    $this->actingAs($staff)->get($thread->url())->assertInertia(fn (Assert $page) => $page
        ->has('posts', 3)->where('posts.1.isHidden', true)->where('posts.1.canModerate', true));
    $this->actingAs(User::factory()->create())->get($thread->url())->assertInertia(fn (Assert $page) => $page->has('posts', 2));

    $this->actingAs($staff)->post("/forums/p/{$reply->id}/restore");
    expect($reply->refresh()->visible)->toBe(Post::VISIBLE)->and($thread->refresh()->replies)->toBe(2);
});

test('the first post stands for the thread and can’t be hidden or deleted alone', function () {
    [$thread] = threadWithReplies();

    $this->actingAs(User::factory()->staff()->create())->post("/forums/p/{$thread->first_post_id}/hide")
        ->assertSessionHasErrors('post');
});

test('deleting for good removes the post and logs an excerpt', function () {
    [$thread, , [, $second]] = threadWithReplies();

    $this->actingAs(User::factory()->staff()->create())->delete("/forums/p/{$second->id}", ['reason' => 'Spam'])
        ->assertRedirect($thread->url());

    expect(Post::find($second->id))->toBeNull()
        ->and($thread->refresh()->replies)->toBe(1)
        ->and(ModerationEntry::where('action', 'post.delete')->first()->details['excerpt'])->toBe('Second reply');
});

test('moderators change who a post shows as, to any character', function () {
    [$thread, $author, [$reply]] = threadWithReplies();
    $owner = User::factory()->create();
    $character = Character::factory()->for($owner, 'owner')->create();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->patch("/forums/p/{$reply->id}/moderate-identity", ['identity' => "character:{$character->id}", 'reason' => 'Import slip'])
        ->assertRedirect();

    expect($reply->refresh())->character_id->toBe($character->id)->user_id->toBe($owner->id);

    $this->actingAs($staff)->patch("/forums/p/{$reply->id}/moderate-identity", ['identity' => 'account', 'account' => $author->name]);
    expect($reply->refresh())->character_id->toBeNull()->user_id->toBe($author->id)
        ->and(ModerationEntry::where('action', 'post.identity')->count())->toBe(2)
        ->and($thread->id)->toBeInt();
});

test('lock, pin, rename and move a thread', function () {
    [$thread] = threadWithReplies();
    $to = Forum::factory()->create();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post("/forums/t/{$thread->id}/lock", ['closed' => true]);
    $this->actingAs($staff)->post("/forums/t/{$thread->id}/pin", ['sticky' => true]);
    $this->actingAs($staff)->post("/forums/t/{$thread->id}/rename", ['subject' => 'A better title']);
    $this->actingAs($staff)->post("/forums/t/{$thread->id}/move", ['forum_id' => $to->id]);

    $thread->refresh();
    expect($thread->is_closed)->toBeTrue()
        ->and($thread->is_sticky)->toBeTrue()
        ->and($thread->subject)->toBe('A better title')
        ->and($thread->forum_id)->toBe($to->id)
        ->and(Post::where('thread_id', $thread->id)->pluck('forum_id')->unique()->all())->toBe([$to->id])
        ->and($to->refresh()->threads)->toBe(1)
        ->and(ModerationEntry::orderBy('id')->pluck('action')->all())->toBe(['thread.lock', 'thread.pin', 'thread.rename', 'thread.move']);
});

test('hidden threads vanish for readers but moderators see and restore them', function () {
    [$thread] = threadWithReplies();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post("/forums/t/{$thread->id}/hide");
    $this->actingAs(User::factory()->create())->get($thread->url())->assertNotFound();
    $this->actingAs($staff)->get($thread->url())->assertOk()->assertInertia(fn (Assert $page) => $page->where('thread.isHidden', true));
    $this->actingAs($staff)->get(Forum::find($thread->forum_id)->url())->assertInertia(fn (Assert $page) => $page->where('threads.0.isHidden', true));

    $this->actingAs($staff)->post("/forums/t/{$thread->id}/restore");
    expect($thread->refresh()->visible)->toBe(Thread::VISIBLE);
});

test('merging moves every post and leaves a link; splitting makes a new thread', function () {
    [$a] = threadWithReplies();
    [$b, , [$bReply]] = threadWithReplies(Forum::find($a->forum_id));
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post("/forums/t/{$a->id}/split", ['posts' => [$bReply->id], 'subject' => 'Nope'])
        ->assertSessionHasErrors('posts');

    $this->actingAs($staff)->post("/forums/t/{$b->id}/merge", ['into' => $a->id])->assertRedirect($a->url());
    expect(Post::where('thread_id', $a->id)->count())->toBe(6)
        ->and($a->refresh()->replies)->toBe(5)
        ->and($b->refresh()->moved_to_id)->toBe($a->id);
    $this->get("/forums/t/{$b->id}/x")->assertRedirect("/forums/t/{$a->id}");

    $this->actingAs($staff)->post("/forums/t/{$a->id}/split", ['posts' => [$bReply->id], 'subject' => 'Side scene'])->assertRedirect();
    $new = Thread::where('subject', 'Side scene')->firstOrFail();
    expect($new->first_post_id)->toBe($bReply->id)
        ->and($a->refresh()->replies)->toBe(4);
});

test('a group moderates only its forums and the forums below them', function () {
    $parent = Forum::factory()->create();
    $child = Forum::factory()->in($parent)->create();
    $elsewhere = Forum::factory()->create();
    $mod = groupModerating($parent);
    [$inChild, , [$childReply]] = threadWithReplies($child);
    [, , [$otherReply]] = threadWithReplies($elsewhere);

    $this->actingAs($mod)->post("/forums/p/{$childReply->id}/hide")->assertRedirect();
    $this->actingAs($mod)->post("/forums/p/{$otherReply->id}/hide")->assertForbidden();
    $this->actingAs($mod)->post("/forums/t/{$inChild->id}/move", ['forum_id' => $elsewhere->id])->assertForbidden();

    $this->actingAs($mod)->get($inChild->url())->assertInertia(fn (Assert $page) => $page->has('moderation.forums', 2));
    $this->actingAs($mod)->get('/moderation/log')->assertOk()->assertInertia(fn (Assert $page) => $page->has('entries', 1));
});

test('members report posts to the moderators of that forum', function () {
    $forum = Forum::factory()->create();
    [$thread, , [$reply]] = threadWithReplies($forum);
    $mod = groupModerating($forum);
    $otherMod = groupModerating(Forum::factory()->create());
    $member = User::factory()->create();

    $this->actingAs($member)->post("/forums/p/{$reply->id}/report", ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($member)->post("/forums/p/{$reply->id}/report", ['reason' => 'Real-life details'])->assertRedirect();
    $this->actingAs($member)->post("/forums/p/{$reply->id}/report", ['reason' => 'Again']);
    expect(Report::count())->toBe(1);

    $this->actingAs($mod)->get('/moderation/reports')->assertInertia(fn (Assert $page) => $page
        ->has('reports', 1)->where('reports.0.reason', 'Real-life details')->where('staff.openReports', 1));
    $this->actingAs($otherMod)->get('/moderation/reports')->assertInertia(fn (Assert $page) => $page->has('reports', 0));
    $this->actingAs(User::factory()->staff()->create())->get('/moderation/reports')->assertInertia(fn (Assert $page) => $page->has('reports', 1));

    $report = Report::firstOrFail();
    $this->actingAs($otherMod)->post("/moderation/reports/{$report->id}/handle", ['note' => 'x'])->assertForbidden();
    $this->actingAs($mod)->post("/moderation/reports/{$report->id}/handle", ['note' => 'Edited it out'])->assertRedirect();

    expect($report->refresh())->status->toBe('handled')->handled_note->toBe('Edited it out')
        ->and(ModerationEntry::where('action', 'report.handle')->exists())->toBeTrue()
        ->and($thread->id)->toBeInt();
});

test('members can’t use moderator tools or the log', function () {
    [$thread, , [$reply]] = threadWithReplies();
    $member = User::factory()->create();

    $this->actingAs($member)->post("/forums/p/{$reply->id}/hide")->assertForbidden();
    $this->actingAs($member)->post("/forums/t/{$thread->id}/lock", ['closed' => true])->assertForbidden();
    $this->actingAs($member)->get('/moderation/log')->assertForbidden();
    $this->actingAs($member)->get($thread->url())->assertInertia(fn (Assert $page) => $page->where('moderation', null));
});

test('the log is searchable', function () {
    [$thread] = threadWithReplies();
    $staff = User::factory()->staff()->create(['name' => 'Ascendancy']);
    $this->actingAs($staff)->post("/forums/t/{$thread->id}/lock", ['closed' => true, 'reason' => 'Scene finished']);
    $this->actingAs($staff)->post("/forums/t/{$thread->id}/pin", ['sticky' => true]);

    $this->actingAs($staff)->get('/moderation/log?q=finished')->assertInertia(fn (Assert $page) => $page
        ->has('entries', 1)->where('entries.0.reason', 'Scene finished')->where('entries.0.by', 'Ascendancy'));
    $this->actingAs($staff)->get('/moderation/log?action=thread.pin')->assertInertia(fn (Assert $page) => $page->has('entries', 1));
});

test('admins choose which groups moderate which forums', function () {
    $forum = Forum::factory()->create();
    $group = Group::factory()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)->get('/moderation/forums')->assertOk();
    $this->actingAs($admin)->put("/moderation/forums/{$forum->id}", ['groups' => [$group->id]])->assertRedirect();

    expect(DB::table('forum_moderators')->where('forum_id', $forum->id)->pluck('group_id')->all())->toBe([$group->id])
        ->and(ModerationEntry::where('action', 'moderators.update')->exists())->toBeTrue();

    $this->actingAs(User::factory()->staff()->create())->get('/moderation/forums')->assertForbidden();
});

test('members edit their own posts at any time, with an optional public reason', function () {
    [$thread, $author, [$reply]] = threadWithReplies();
    $thread->forceFill(['is_closed' => true])->save();

    $this->actingAs($author)->patch("/forums/p/{$reply->id}", ['message' => 'Better reply', 'reason' => 'Fixed the timeline'])
        ->assertRedirect();
    $this->actingAs($author)->patch("/forums/p/{$reply->id}", ['message' => 'Best reply'])->assertRedirect();

    expect($reply->refresh()->message)->toBe('Best reply')
        ->and($reply->edited_by_moderator)->toBeFalse()
        ->and(PostRevision::where('post_id', $reply->id)->orderBy('id')->pluck('reason')->all())->toBe(['Fixed the timeline', null]);

    auth()->logout();
    $this->get($thread->url())->assertInertia(fn (Assert $page) => $page
        ->where('posts.1.canEdit', false)
        ->where('posts.1.edit.byAuthor', true)
        ->where('posts.1.edit.byModerator', false));
    $this->get("/forums/p/{$reply->id}/history")->assertInertia(fn (Assert $page) => $page
        ->has('revisions', 2)
        ->where('revisions.1.reason', 'Fixed the timeline')
        ->where('revisions.1.byAuthor', true));
});

test('member and moderator edits share one history', function () {
    [, $author, [$reply]] = threadWithReplies();

    $this->actingAs($author)->patch("/forums/p/{$reply->id}", ['message' => 'Mine', 'reason' => 'Typo']);
    $this->actingAs(User::factory()->staff()->create())->patch("/forums/p/{$reply->id}/moderate", ['message' => 'Tidied', 'reason' => 'Rules']);

    $this->get("/forums/p/{$reply->id}/history")->assertInertia(fn (Assert $page) => $page
        ->has('revisions', 2)
        ->where('revisions.0.byModerator', true)
        ->where('revisions.0.reason', 'Rules')
        ->where('revisions.1.byAuthor', true)
        ->where('revisions.1.reason', 'Typo'));
});
