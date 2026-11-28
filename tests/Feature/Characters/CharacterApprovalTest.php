<?php

use App\Characters\CharacterWorkflow;
use App\Enums\CharacterStatus;
use App\Enums\Permission;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\Group;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function pendingCharacter(?User $owner = null): Character
{
    $owner ??= User::factory()->create();
    $character = Character::factory()->for($owner, 'owner')->status(CharacterStatus::Draft)->create();
    app(CharacterWorkflow::class)->submit($character, $owner, 'Ready for a look.');

    return $character->refresh();
}

test('submitting sends a draft to the queue with the player’s note', function () {
    $character = pendingCharacter();

    expect($character->status)->toBe(CharacterStatus::Pending)
        ->and($character->submitted_at)->not->toBeNull()
        ->and($character->events()->first()->note)->toBe('Ready for a look.');
});

test('owners with the bypass flag skip the queue', function () {
    $owner = User::factory()->create(['bypass_approval' => true]);

    $this->actingAs($owner)->post('/characters', profileData())->assertSessionHasNoErrors();
    $character = Character::where('name', 'Nikolai Brandon')->firstOrFail();
    $this->actingAs($owner)->post("/characters/{$character->id}/submit")->assertRedirect($character->url());

    expect($character->refresh()->status)->toBe(CharacterStatus::Approved)
        ->and($character->events()->pluck('action')->all())->toBe(['approved', 'submitted']);
});

test('staff see pending characters next to pending accounts', function () {
    $character = pendingCharacter();
    User::factory()->pending()->create();

    $this->actingAs(User::factory()->staff()->create())->get('/staff/approvals')
        ->assertInertia(fn (Assert $page) => $page
            ->component('staff/Approvals')
            ->has('accounts', 1)
            ->has('characters', 1)
            ->where('characters.0.profile.id', $character->id)
            ->where('characters.0.submitNote', 'Ready for a look.'));
});

test('a group that only approves characters sees just that half of the queue', function () {
    $group = Group::factory()->create();
    $group->grant(Permission::ApproveCharacters);
    $reviewer = User::factory()->withTwoFactor()->create();
    $group->members()->attach($reviewer);
    pendingCharacter();
    $waiting = User::factory()->pending()->create();

    $this->actingAs($reviewer)->get('/staff/approvals')
        ->assertInertia(fn (Assert $page) => $page->where('accounts', null)->has('characters', 1));
    $this->actingAs($reviewer)->post("/staff/approvals/{$waiting->id}/approve")->assertForbidden();
});

test('staff approve with an optional note the player can see', function () {
    $character = pendingCharacter();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post("/staff/approvals/characters/{$character->id}/approve", ['note' => 'Welcome!'])
        ->assertRedirect();

    $character->refresh();
    expect($character->status)->toBe(CharacterStatus::Approved)
        ->and($character->approved_at)->not->toBeNull()
        ->and(Character::forumPostAsFor($character->owner)->pluck('id')->all())->toContain($character->id);

    $this->actingAs($character->owner)->get($character->url())
        ->assertInertia(fn (Assert $page) => $page
            ->where('history.0.action', 'approved')
            ->where('history.0.note', 'Welcome!'));
});

test('rejecting needs a note, which the player sees on the profile', function () {
    $character = pendingCharacter();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post("/staff/approvals/characters/{$character->id}/reject", ['note' => ''])
        ->assertSessionHasErrors('note');
    $this->actingAs($staff)->post("/staff/approvals/characters/{$character->id}/reject", ['note' => 'Please lower the strength.'])
        ->assertRedirect();

    expect($character->refresh()->status)->toBe(CharacterStatus::Rejected);

    $this->actingAs($character->owner)->get($character->url())
        ->assertInertia(fn (Assert $page) => $page
            ->where('decision.note', 'Please lower the strength.')
            ->where('can.submit', true));

    // Resubmitting puts it back in the queue; the history keeps everything.
    $this->actingAs($character->owner)->post("/characters/{$character->id}/submit");
    expect($character->refresh()->status)->toBe(CharacterStatus::Pending)
        ->and($character->events()->pluck('action')->all())->toBe(['submitted', 'rejected', 'submitted']);
});

test('only pending characters can be decided', function () {
    $character = Character::factory()->create();

    $this->actingAs(User::factory()->staff()->create())
        ->post("/staff/approvals/characters/{$character->id}/approve")
        ->assertSessionHasErrors('status');
});

test('members cannot use the character queue', function () {
    $character = pendingCharacter();

    $this->actingAs(User::factory()->withTwoFactor()->create())
        ->post("/staff/approvals/characters/{$character->id}/approve")->assertForbidden();
});

test('staff turn the bypass flag on and off from the member page', function () {
    $member = User::factory()->create();
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->get($member->profileUrl())
        ->assertInertia(fn (Assert $page) => $page->where('staffTools.bypass', false));
    $this->actingAs($staff)->put("/staff/members/{$member->id}/bypass", ['bypass' => true])->assertRedirect();

    expect($member->refresh()->bypass_approval)->toBeTrue();

    $this->actingAs(User::factory()->create())->get($member->profileUrl())
        ->assertInertia(fn (Assert $page) => $page->where('staffTools', null));
});

test('the waiting count covers accounts and characters', function () {
    pendingCharacter();
    User::factory()->pending()->create();

    $this->actingAs(User::factory()->staff()->create())->get('/characters')
        ->assertInertia(fn (Assert $page) => $page->where('staff.pendingApprovals', 2)->where('staff.characters', true));
});

test('character events record who decided', function () {
    $character = pendingCharacter();
    $staff = User::factory()->staff()->create();

    app(CharacterWorkflow::class)->approve($character, $staff);

    expect(CharacterEvent::where('action', 'approved')->value('user_id'))->toBe($staff->id);
});
