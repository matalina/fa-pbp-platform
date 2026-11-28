<?php

use App\Models\Character;
use App\Models\Group;
use App\Models\ModerationEntry;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{0: User, 1: User, 2: Character, 3: Post, 4: Post}
 */
function returningPlayer(): array
{
    $old = User::factory()->create(['name' => 'Oldlogin', 'mybb_uid' => 7001, 'password' => 'old-password-123']);
    $new = User::factory()->create(['name' => 'Newlogin']);
    $main = Character::factory()->create(['id' => 7001, 'user_id' => $old->id, 'first_name' => 'Mara', 'last_name' => 'Example', 'name' => 'Mara Example']);
    $thread = Thread::factory()->create(['user_id' => $old->id, 'character_id' => $main->id]);
    $asCharacter = Post::factory()->create(['thread_id' => $thread->id, 'user_id' => $old->id, 'character_id' => $main->id]);
    $asAccount = Post::factory()->create(['thread_id' => $thread->id, 'user_id' => $old->id, 'character_id' => null]);

    return [$old, $new, $main, $asCharacter, $asAccount];
}

test('the preview shows what a merge would change before anything happens', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    [$old, $new] = returningPlayer();

    $this->actingAs($admin)->get('/admin/merge?source=Oldlogin&target=Newlogin&mode=character')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Merge')
            ->where('problem', null)
            ->where('preview.counts.characters', 1)
            ->where('preview.counts.posts', 2)
            ->where('preview.counts.accountPosts', 1)
            ->where('preview.counts.asCharacter', 'Mara Example'));

    expect(Character::query()->find(7001)->user_id)->toBe($old->id);
});

test('merging as a character turns the old account posts into the character', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    [$old, $new, $main, $asCharacter, $asAccount] = returningPlayer();

    $this->actingAs($admin)->post('/admin/merge', ['source' => $old->id, 'target' => $new->id, 'mode' => 'character'])
        ->assertRedirect("/staff/members/{$new->id}");

    expect($main->fresh()->user_id)->toBe($new->id)
        ->and($asCharacter->fresh()->user_id)->toBe($new->id)
        ->and($asAccount->fresh()->user_id)->toBe($new->id)
        ->and($asAccount->fresh()->character_id)->toBe($main->id)
        ->and($old->fresh()->merged_into_id)->toBe($new->id)
        ->and($old->fresh()->password)->toBeNull();

    $entry = ModerationEntry::query()->where('action', 'account.merge')->firstOrFail();
    expect($entry->details['account_posts'])->toBe([$asAccount->id]);

    auth()->logout();
    $this->post('/login', ['login' => 'Oldlogin', 'password' => 'old-password-123']);
    $this->assertGuest();
});

test('merging as the same person keeps account posts as the account and moves groups', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    [$old, $new, , , $asAccount] = returningPlayer();
    $group = Group::factory()->create();
    $old->groups()->attach($group->id);

    $this->actingAs($admin)->post('/admin/merge', ['source' => $old->id, 'target' => $new->id, 'mode' => 'person'])->assertRedirect();

    expect($asAccount->fresh()->user_id)->toBe($new->id)
        ->and($asAccount->fresh()->character_id)->toBeNull()
        ->and($new->fresh()->groups()->whereKey($group->id)->exists())->toBeTrue()
        ->and($old->fresh()->groups()->count())->toBe(0);
});

test('admins and already merged logins can’t be merged away', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $other = User::factory()->create();

    $this->actingAs($admin)->post('/admin/merge', ['source' => $admin->id, 'target' => $other->id, 'mode' => 'person'])
        ->assertSessionHasErrors('source');
    $this->actingAs($admin)->get("/admin/merge?source={$other->name}&target={$other->name}")
        ->assertInertia(fn (Assert $page) => $page->where('problem', 'Choose two different accounts.'));
});
