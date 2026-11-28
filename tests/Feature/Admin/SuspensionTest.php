<?php

use App\Models\Character;
use App\Models\Forum;
use App\Models\MemberSuspension;
use App\Models\ModerationEntry;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Moderation\ModerationLog;
use App\Moderation\Suspensions;
use Inertia\Testing\AssertableInertia as Assert;

function suspendedMember(array $scopes, ?int $days = 7): User
{
    $member = User::factory()->create(['name' => 'Rowdy']);
    app(Suspensions::class)->suspend(User::factory()->staff()->create(), $member, $scopes, $days, 'Cooling off');

    return $member;
}

test('staff suspend a member from posting, chat and messages, and it is logged', function () {
    $staff = User::factory()->staff()->create();
    $member = User::factory()->create(['name' => 'Rowdy']);

    $this->actingAs($staff)->post("/staff/members/{$member->id}/suspensions", [
        'scopes' => ['posting', 'chat'],
        'length' => '7',
        'reason' => 'Flaming in OOC',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $suspension = MemberSuspension::query()->firstOrFail();
    expect($suspension->posting)->toBeTrue()
        ->and($suspension->chat)->toBeTrue()
        ->and($suspension->messages)->toBeFalse()
        ->and($suspension->until?->isAfter(now()->addDays(6)))->toBeTrue()
        ->and(ModerationEntry::query()->where('action', 'member.suspend')->where('target_user_id', $member->id)->exists())->toBeTrue();
});

test('a suspended member can read but not post a reply', function () {
    $member = suspendedMember(['posting']);
    $thread = Thread::factory()->create();
    Post::factory()->create(['thread_id' => $thread->id]);

    $this->actingAs($member)->get($thread->url())->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('suspension', fn ($line) => str_contains((string) $line, 'posting')));

    $this->actingAs($member)->from($thread->url())->post("/forums/t/{$thread->id}/reply", ['message' => 'Still here', 'identity' => 'account'])
        ->assertRedirect($thread->url());

    expect(Post::query()->where('user_id', $member->id)->exists())->toBeFalse();
});

test('a suspension from chat stops speaking in chat, with the reason why', function () {
    $member = suspendedMember(['chat']);

    $this->actingAs($member)->get('/chat/ooc')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cannotPost', fn ($line) => str_contains((string) $line, 'suspended you from chat')));
    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Hi', 'as' => 'account'])->assertForbidden();
});

test('a suspension from messages stops new conversations', function () {
    $member = suspendedMember(['messages'], null);
    $other = User::factory()->create();

    $this->actingAs($member)->postJson('/messages', ['subject' => 'Plans', 'message' => 'Hello', 'to' => [$other->id]])
        ->assertForbidden()->assertJsonPath('message', 'Staff suspended you from private messages until they lift it.');
});

test('lifting a suspension, or letting it run out, lets the member post again', function () {
    $member = suspendedMember(['posting'], 1);
    $suspensions = app(Suspensions::class);

    expect($suspensions->blocking($member, 'posting'))->not->toBeNull();

    $this->travel(2)->days();
    expect((new Suspensions(app(ModerationLog::class)))->blocking($member, 'posting'))->toBeNull();

    $this->travelBack();
    $staff = User::factory()->staff()->create();
    $suspension = MemberSuspension::query()->firstOrFail();
    $this->actingAs($staff)->post("/staff/members/{$member->id}/suspensions/{$suspension->id}/lift")->assertRedirect();

    expect($suspension->fresh()->lifted_at)->not->toBeNull()
        ->and((new Suspensions(app(ModerationLog::class)))->blocking($member, 'posting'))->toBeNull();
});

test('a banned login is signed out and cannot sign in again', function () {
    $staff = User::factory()->staff()->create();
    $member = User::factory()->create(['name' => 'Spammer', 'password' => 'a-long-password-1']);

    $this->actingAs($staff)->post("/staff/members/{$member->id}/ban", ['reason' => 'Spam'])->assertRedirect();
    expect($member->fresh()->banned_at)->not->toBeNull();

    $this->actingAs($member->fresh())->get('/forums')->assertRedirect('/login');
    $this->assertGuest();

    $this->post('/login', ['login' => 'Spammer', 'password' => 'a-long-password-1'])->assertSessionHasErrors('login');
    $this->assertGuest();

    $this->actingAs($staff)->delete("/staff/members/{$member->id}/ban")->assertRedirect();
    expect($member->fresh()->banned_at)->toBeNull();
});

test('nobody suspends themselves, and only admins act on staff', function () {
    $staff = User::factory()->staff()->create();
    $other = User::factory()->staff()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($staff)->post("/staff/members/{$staff->id}/ban", ['reason' => 'x'])->assertForbidden();
    $this->actingAs($staff)->post("/staff/members/{$other->id}/ban", ['reason' => 'x'])->assertForbidden();
    $this->actingAs($staff)->post("/staff/members/{$admin->id}/ban", ['reason' => 'x'])->assertForbidden();
    $this->actingAs($admin)->post("/staff/members/{$other->id}/suspensions", ['scopes' => ['chat'], 'length' => '1', 'reason' => 'x'])
        ->assertRedirect()->assertSessionHasNoErrors();
});

test('members who are not staff cannot open the members pages', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->get('/staff/members')->assertForbidden();
    $this->actingAs($member)->post("/staff/members/{$member->id}/ban", ['reason' => 'x'])->assertForbidden();
});

test('staff find members and see their characters; emails show to admins only', function () {
    $staff = User::factory()->staff()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $member = User::factory()->create(['name' => 'Quietly', 'email' => 'quietly@example.test']);
    Character::factory()->create(['user_id' => $member->id, 'first_name' => 'Ivan', 'last_name' => 'Example', 'name' => 'Ivan Example']);

    $this->actingAs($staff)->get('/staff/members?q=ivan')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/Members')
            ->where('members.0.name', 'Quietly')->where('members.0.email', null)->where('members.0.characters', 1));

    $this->actingAs($admin)->get("/staff/members/{$member->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('staff/Member')
            ->where('member.email', 'quietly@example.test')->where('characters.0.name', 'Ivan Example'));

    $this->actingAs($staff)->get("/staff/members/{$member->id}")
        ->assertInertia(fn (Assert $page) => $page->where('member.email', null));
});

test('staff rename an account at any time, and the rename is logged', function () {
    $staff = User::factory()->staff()->create();
    $member = User::factory()->create(['name' => 'Oldname']);

    $this->actingAs($staff)->put("/staff/members/{$member->id}/name", ['name' => 'Newname'])->assertSessionHasNoErrors();

    expect($member->fresh()->name)->toBe('Newname')
        ->and(ModerationEntry::query()->where('action', 'member.rename')->value('details'))->toBe(['from' => 'Oldname', 'to' => 'Newname']);
});

test('the audit log lists admin actions only', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $member = User::factory()->create();
    app(Suspensions::class)->suspend($admin, $member, ['chat'], 1, 'Test');
    ModerationEntry::create(['user_id' => $admin->id, 'action' => 'post.hide']);

    $this->actingAs($admin)->get('/moderation/log?area=admin')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.action', 'Suspended a member'));
});

test('forum posting is still open to members who are not suspended', function () {
    $member = User::factory()->create();
    $thread = Thread::factory()->create(['forum_id' => Forum::factory()->create()->id]);
    Post::factory()->create(['thread_id' => $thread->id]);

    $this->actingAs($member)->post("/forums/t/{$thread->id}/reply", ['message' => 'Fine to post', 'identity' => 'account'])->assertRedirect();

    expect(Post::query()->where('user_id', $member->id)->exists())->toBeTrue();
});
