<?php

use App\Actions\Accounts\DeleteMember;
use App\Enums\NotificationKind;
use App\Enums\Permission;
use App\Messages\ConversationWriter;
use App\Models\Conversation;
use App\Models\Forum;
use App\Models\Group;
use App\Models\PrivateMessage;
use App\Models\Report;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function safetyConversation(User $from, array $to): Conversation
{
    return app(ConversationWriter::class)->start($from, collect($to), 'Trouble', 'Something unpleasant');
}

test('a blocked account can’t start a conversation with you or add you to one', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();

    $this->actingAs($alice)->post('/settings/messages/blocks', ['user' => $bob->id])->assertRedirect();

    $this->actingAs($bob)->post('/messages', [
        'to' => [$alice->id], 'subject' => 'Hi', 'message' => 'Hello',
    ])->assertSessionHasErrors(['to' => "{$alice->name} isn’t taking messages from you."]);

    $conversation = safetyConversation($bob, [$cara]);
    $this->actingAs($bob)->post("/messages/{$conversation->id}/people", ['users' => [$alice->id]])
        ->assertSessionHasErrors('users');

    // Anyone else can still add Alice; and Alice can unblock.
    $this->actingAs($cara)->post("/messages/{$conversation->id}/people", ['users' => [$alice->id]])->assertRedirect();
    $this->actingAs($alice)->delete("/settings/messages/blocks/{$bob->id}")->assertRedirect();
    expect(DB::table('account_blocks')->count())->toBe(0);
});

test('staff can’t be blocked, and staff can message someone who blocked them', function () {
    $alice = User::factory()->create();
    $staff = User::factory()->staff()->create();

    $this->actingAs($alice)->post('/settings/messages/blocks', ['user' => $staff->id])->assertSessionHasErrors('user');

    DB::table('account_blocks')->insert(['user_id' => $alice->id, 'blocked_user_id' => $staff->id]);
    $this->actingAs($staff)->post('/messages', ['to' => [$alice->id], 'subject' => 'Hi', 'message' => 'A word'])
        ->assertSessionHasNoErrors();
});

test('the settings page lists who you blocked', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $this->actingAs($alice)->post('/settings/messages/blocks', ['user' => $bob->id]);

    $this->actingAs($alice)->get('/settings/messages')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/Messages')->where('blocked.0.name', $bob->name));
});

test('staff can’t read private messages until a participant reports one', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $staff = User::factory()->staff()->create();
    $conversation = safetyConversation($alice, [$bob]);
    $other = safetyConversation($alice, [$bob]);
    $message = PrivateMessage::where('conversation_id', $conversation->id)->sole();

    $this->actingAs($staff)->get($conversation->url())->assertNotFound();

    $this->actingAs($bob)->post("/messages/m/{$message->id}/report", ['reason' => 'Harassment'])->assertRedirect();

    $report = Report::sole();
    expect($report->kind)->toBe('message')
        ->and($report->conversation_id)->toBe($conversation->id)
        ->and($report->forum_id)->toBeNull();

    // Now that conversation opens to moderators, read-only, and no other.
    $this->actingAs($staff)->get($conversation->url())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('conversation.asModerator', true)->where('reply', null));
    $this->actingAs($staff)->get($other->url())->assertNotFound();
    $this->actingAs($staff)->post("/messages/{$conversation->id}/reply", ['message' => 'x'])->assertNotFound();
});

test('only participants can report a message', function () {
    [$alice, $bob, $stranger] = User::factory()->count(3)->create();
    safetyConversation($alice, [$bob]);

    $this->actingAs($stranger)->post('/messages/m/'.PrivateMessage::sole()->id.'/report', ['reason' => 'x'])->assertNotFound();
    expect(Report::count())->toBe(0);
});

test('message reports go to staff and site-wide moderators, not forum-only ones', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $staff = User::factory()->staff()->create();
    $globalGroup = Group::factory()->create();
    DB::table('group_permissions')->insert(['group_id' => $globalGroup->id, 'permission' => Permission::ModerateForums->value]);
    $global = User::factory()->create();
    $global->groups()->attach($globalGroup->id);
    $forumGroup = Group::factory()->create();
    DB::table('forum_moderators')->insert(['forum_id' => Forum::factory()->create()->id, 'group_id' => $forumGroup->id]);
    $forumOnly = User::factory()->create();
    $forumOnly->groups()->attach($forumGroup->id);

    safetyConversation($alice, [$bob]);
    $this->actingAs($bob)->post('/messages/m/'.PrivateMessage::sole()->id.'/report', ['reason' => 'Harassment']);

    $told = UserNotification::where('kind', NotificationKind::Report)->pluck('user_id')->all();
    expect($told)->toContain($staff->id)->toContain($global->id)->not->toContain($forumOnly->id);

    $this->actingAs($forumOnly)->get('/messages/'.Conversation::sole()->id)->assertNotFound();

    $this->actingAs($staff)->get('/moderation/reports')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('reports.0.message.conversation', 'Trouble')->where('openCount', 1));

    $this->actingAs($staff)->post('/moderation/reports/'.Report::sole()->id.'/handle', ['note' => 'Spoke to Alice'])->assertRedirect();
    expect(Report::sole()->status)->toBe(Report::HANDLED)
        ->and(UserNotification::where('kind', NotificationKind::Report)->count())->toBe(0);
});

test('deleting an account keeps its messages and drops its blocks', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = safetyConversation($alice, [$bob]);
    DB::table('account_blocks')->insert(['user_id' => $alice->id, 'blocked_user_id' => $bob->id]);

    app(DeleteMember::class)->handle($alice);

    expect(PrivateMessage::where('user_id', $alice->id)->count())->toBe(1)
        ->and(DB::table('account_blocks')->count())->toBe(0);

    $this->actingAs($bob)->get($conversation->url())
        ->assertInertia(fn (Assert $page) => $page->where('messages.0.author.name', 'Deleted member')
            ->where('people', fn ($people) => collect($people)->contains('name', 'Deleted member')));
});
