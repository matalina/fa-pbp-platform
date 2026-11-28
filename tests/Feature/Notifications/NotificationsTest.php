<?php

use App\Characters\CharacterWorkflow;
use App\Enums\ApprovalStatus;
use App\Enums\CharacterStatus;
use App\Enums\NotificationKind;
use App\Events\NotificationsChanged;
use App\Events\ReplyPosted;
use App\Forums\PostWriter;
use App\Forums\Subscriptions;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

function subscribedThread(?Forum $forum = null): array
{
    $author = User::factory()->create();
    $reader = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $thread = app(PostWriter::class)->startThread($author, $forum ?? Forum::factory()->create(), 'The Last King', 'Opening', null);
    app(Subscriptions::class)->set($reader, $thread, true);

    return [$thread, $author, $reader];
}

function moderatorOf(Forum $forum): User
{
    $group = Group::factory()->create();
    DB::table('forum_moderators')->insert(['forum_id' => $forum->id, 'group_id' => $group->id]);
    $mod = User::factory()->create();
    $group->members()->attach($mod);

    return $mod;
}

test('replies in a subscribed thread share one notification until it is read', function () {
    [$thread, $author, $reader] = subscribedThread();
    $writer = app(PostWriter::class);

    $first = $writer->reply($author, $thread, 'One', null);
    $writer->reply($author, $thread, 'Two', null);
    $writer->reply($author, $thread, 'Three', null);

    $notes = UserNotification::where('user_id', $reader->id)->get();
    expect($notes)->toHaveCount(1)
        ->and($notes[0]->kind)->toBe(NotificationKind::Reply)
        ->and($notes[0]->count)->toBe(3)
        ->and($notes[0]->post_id)->toBe($first->id);

    $this->actingAs($reader)->get('/notifications/recent')
        ->assertOk()
        ->assertJsonPath('unread', 1)
        ->assertJsonPath('items.0.text', '3 new replies in The Last King');

    // Reading the thread clears it; the next reply starts a new one.
    $this->actingAs($reader)->get($thread->url())->assertOk();
    expect(UserNotification::where('user_id', $reader->id)->whereNull('read_at')->count())->toBe(0);

    $writer->reply($author, $thread, 'Four', null);
    expect(UserNotification::where('user_id', $reader->id)->whereNull('read_at')->count())->toBe(1);
});

test('nobody is notified about their own post', function () {
    [$thread, $author] = subscribedThread();
    app(Subscriptions::class)->set($author, $thread, true);

    app(PostWriter::class)->reply($author, $thread, 'Talking to myself', null);

    expect(UserNotification::where('user_id', $author->id)->count())->toBe(0);
});

test('members are never told about posts in forums they cannot see', function () {
    $forum = Forum::factory()->privateTo(Group::factory()->create())->create();
    [$thread, $author, $reader] = subscribedThread($forum);
    $author->groups()->attach($forum->groups()->first()->id);

    app(PostWriter::class)->reply($author, $thread, 'Secret', null);

    expect(UserNotification::where('user_id', $reader->id)->count())->toBe(0);
});

test('NSFW posts are not notified to under-18s or members without a birthdate', function () {
    [$thread, $author, $adult] = subscribedThread();
    $minor = User::factory()->create(['birthdate' => now()->subYears(15)]);
    $unknown = User::factory()->create();
    app(Subscriptions::class)->set($minor, $thread, true);
    app(Subscriptions::class)->set($unknown, $thread, true);

    app(PostWriter::class)->reply($author, $thread, 'Mature', null, ['nsfw' => true]);

    expect(UserNotification::where('user_id', $adult->id)->count())->toBe(1)
        ->and(UserNotification::where('user_id', $minor->id)->count())->toBe(0)
        ->and(UserNotification::where('user_id', $unknown->id)->count())->toBe(0);
});

test('a post hidden after the notification drops out of the bell', function () {
    [$thread, $author, $reader] = subscribedThread();
    $reply = app(PostWriter::class)->reply($author, $thread, 'Oops', null);

    $reply->forceFill(['visible' => Post::HIDDEN])->save();

    $this->actingAs($reader)->get('/notifications/recent')->assertJsonCount(0, 'items');
    expect(UserNotification::where('user_id', $reader->id)->count())->toBe(0);
});

test('quoting a post tells its author, once, instead of a reply notification', function () {
    [$thread, $author, $reader] = subscribedThread();
    $writer = app(PostWriter::class);
    $readerPost = $writer->reply($reader, $thread, 'My words', null);
    app(Subscriptions::class)->set($reader, $thread, true);

    $writer->reply($author, $thread, "[quote='{$reader->name}' pid='{$readerPost->id}']My words[/quote]\nIndeed.", null);

    $notes = UserNotification::where('user_id', $reader->id)->get();
    expect($notes)->toHaveCount(1)->and($notes[0]->kind)->toBe(NotificationKind::Quote);
});

test('turning a kind off stops it', function () {
    [$thread, $author, $reader] = subscribedThread();

    $this->actingAs($reader)->put('/settings/notifications', ['on' => ['mention', 'quote']])->assertRedirect();
    expect($reader->fresh()->notifications_off)->toContain('reply');

    app(PostWriter::class)->reply($author, $thread, 'Hello', null);

    expect(UserNotification::where('user_id', $reader->id)->count())->toBe(0);
});

test('the settings page lists only the kinds the member could get', function () {
    $this->actingAs(User::factory()->create())->get('/settings/notifications')
        ->assertInertia(fn ($page) => $page->component('settings/Notifications')
            ->where('kinds', fn ($kinds) => collect($kinds)->pluck('kind')->doesntContain('queue')
                && collect($kinds)->pluck('kind')->contains('reply')));

    $this->actingAs(User::factory()->staff()->create())->get('/settings/notifications')
        ->assertInertia(fn ($page) => $page->where('kinds', fn ($kinds) => collect($kinds)->pluck('kind')->contains('queue')));
});

test('opening a notification marks it read and goes to the post; others are not yours', function () {
    [$thread, $author, $reader] = subscribedThread();
    $reply = app(PostWriter::class)->reply($author, $thread, 'Hello', null);
    $note = UserNotification::where('user_id', $reader->id)->firstOrFail();

    $this->actingAs($author)->get("/notifications/{$note->id}")->assertNotFound();
    $this->actingAs($reader)->get("/notifications/{$note->id}")->assertRedirect($reply->url());

    expect($note->fresh()->read_at)->not->toBeNull();
});

test('mark one and mark all read', function () {
    [$thread, $author, $reader] = subscribedThread();
    $other = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Another', 'x', null);
    app(Subscriptions::class)->set($reader, $other, true);
    app(PostWriter::class)->reply($author, $thread, 'a', null);
    app(PostWriter::class)->reply($author, $other, 'b', null);
    $first = UserNotification::where('user_id', $reader->id)->firstOrFail();

    $this->actingAs($reader)->postJson("/notifications/{$first->id}/read")->assertJsonPath('unread', 1);
    $this->actingAs($reader)->postJson('/notifications/read')->assertJsonPath('unread', 0);

    $this->actingAs($reader)->get('/notifications')
        ->assertInertia(fn ($page) => $page->component('notifications/Index')->where('unread', 0)->has('items', 2));
});

test('the bell count is shared with every page and changes are broadcast', function () {
    Event::fake([NotificationsChanged::class]);
    [$thread, $author, $reader] = subscribedThread();

    app(PostWriter::class)->reply($author, $thread, 'Hi', null);

    Event::assertDispatched(NotificationsChanged::class, fn (NotificationsChanged $e) => $e->userId === $reader->id && $e->unread === 1
        && $e->broadcastOn()->name === "private-App.Models.User.{$reader->id}");

    $this->actingAs($reader)->get('/forums')->assertInertia(fn ($page) => $page->where('notifications.unread', 1));
});

test('posting never sends notification emails', function () {
    Mail::fake();
    Notification::fake();
    [$thread, $author] = subscribedThread();

    app(PostWriter::class)->reply($author, $thread, 'Hi', null);

    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

test('a submitted character waits in the queue for staff, and leaves it when decided', function () {
    $staff = User::factory()->staff()->create();
    $member = User::factory()->create();
    $owner = User::factory()->create();
    $character = Character::factory()->status(CharacterStatus::Draft)->create(['user_id' => $owner->id]);

    app(CharacterWorkflow::class)->submit($character, $owner);

    $queue = UserNotification::where('kind', NotificationKind::Queue)->get();
    expect($queue->pluck('user_id')->all())->toBe([$staff->id]);
    $this->actingAs($staff)->get('/notifications/recent')
        ->assertJsonPath('items.0.text', "{$character->name} is waiting for approval");

    app(CharacterWorkflow::class)->approve($character->fresh(), $staff, 'Lovely work');

    expect(UserNotification::where('kind', NotificationKind::Queue)->count())->toBe(0)
        ->and(UserNotification::where('user_id', $member->id)->count())->toBe(0);

    $this->actingAs($owner)->get('/notifications/recent')
        ->assertJsonPath('items.0.text', "Staff approved {$character->name}")
        ->assertJsonPath('items.0.detail', 'Lovely work');
});

test('a rejected character tells the owner with the note', function () {
    $staff = User::factory()->staff()->create();
    $owner = User::factory()->create();
    $character = Character::factory()->status(CharacterStatus::Pending)->create(['user_id' => $owner->id]);

    app(CharacterWorkflow::class)->reject($character, $staff, 'Needs a surname');

    $this->actingAs($owner)->get('/notifications/recent')
        ->assertJsonPath('items.0.text', "Staff did not approve {$character->name}")
        ->assertJsonPath('items.0.detail', 'Needs a surname');
});

test('a confirmed sign-up waits for staff; approving it tells the member in the app and by email', function () {
    Mail::fake();
    $staff = User::factory()->staff()->create();
    $signup = User::factory()->pending()->unverified()->create();

    expect(UserNotification::where('kind', NotificationKind::Queue)->count())->toBe(0);

    $signup->forceFill(['email_verified_at' => now()])->save();
    expect(UserNotification::where('user_id', $staff->id)->where('kind', NotificationKind::Queue)->count())->toBe(1);

    $this->actingAs($staff)->post("/staff/approvals/{$signup->id}/approve")->assertRedirect();

    expect($signup->fresh()->approval_status)->toBe(ApprovalStatus::Approved)
        ->and(UserNotification::where('kind', NotificationKind::Queue)->count())->toBe(0)
        ->and(UserNotification::where('user_id', $signup->id)->where('kind', NotificationKind::Account)->count())->toBe(1);
});

test('a report reaches only the moderators who cover that forum, and clears when handled', function () {
    $forum = Forum::factory()->create();
    $elsewhere = Forum::factory()->create();
    $mod = moderatorOf($forum);
    $otherMod = moderatorOf($elsewhere);
    $staff = User::factory()->staff()->create();
    [$thread, $author] = subscribedThread($forum);
    $post = Post::query()->where('thread_id', $thread->id)->firstOrFail();
    $reporter = User::factory()->create();

    $this->actingAs($reporter)->post("/forums/p/{$post->id}/report", ['reason' => 'Spam'])->assertRedirect();

    $told = UserNotification::where('kind', NotificationKind::Report)->pluck('user_id')->sort()->values()->all();
    expect($told)->toBe(collect([$mod->id, $staff->id])->sort()->values()->all())
        ->and($told)->not->toContain($otherMod->id);

    $report = DB::table('reports')->first();
    $this->actingAs($staff)->post("/moderation/reports/{$report->id}/handle", ['note' => 'Removed'])->assertRedirect();

    expect(UserNotification::where('kind', NotificationKind::Report)->count())->toBe(0);
});

test('guests and other members cannot reach the notification pages', function () {
    $this->get('/notifications')->assertRedirect('/login');
    $this->getJson('/notifications/recent')->assertUnauthorized();
});

test('a thread reply is announced live on the thread channel', function () {
    Event::fake([ReplyPosted::class]);
    [$thread, $author] = subscribedThread();

    $reply = app(PostWriter::class)->reply($author, $thread, 'Live', null);

    Event::assertDispatched(ReplyPosted::class, fn ($e) => $e->postId === $reply->id
        && $e->broadcastOn()->name === "private-forums.thread.{$thread->id}"
        && $e->broadcastWith() === ['postId' => $reply->id, 'by' => $author->name]);
});
