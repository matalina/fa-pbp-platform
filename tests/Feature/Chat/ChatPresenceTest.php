<?php

use App\Models\Character;
use App\Models\User;

test('the people list shows who is here, as who they speak as', function () {
    $viewer = User::factory()->create();
    $member = User::factory()->create(['name' => 'Wren']);
    $character = Character::factory()->create(['user_id' => $member->id, 'first_name' => 'Nox', 'last_name' => 'Durante']);

    $this->actingAs($member)->postJson('/chat/ooc/presence', ['as' => "c{$character->id}"])->assertOk();
    $this->actingAs($viewer)->postJson('/chat/ooc/presence', ['as' => 'account'])->assertOk();

    $this->actingAs($viewer)->getJson('/chat/ooc/people')
        ->assertOk()
        ->assertJsonCount(2, 'people')
        ->assertJsonPath('hidden', 0);

    $nox = collect($this->actingAs($viewer)->getJson('/chat/ooc/people')->json('people'))->firstWhere('who.name', 'Nox Durante');
    expect($nox['who']['owner'])->toBe('Wren')->and($nox['who']['kind'])->toBe('character');
});

test('hidden members show to others only as a count; staff see them marked hidden', function () {
    $hidden = User::factory()->create(['name' => 'Ghost', 'hide_online' => true]);
    $viewer = User::factory()->create();
    $staff = User::factory()->staff()->create();

    $this->actingAs($hidden)->postJson('/chat/ooc/presence', ['as' => 'account']);

    $this->actingAs($viewer)->getJson('/chat/ooc/people')->assertJsonCount(0, 'people')->assertJsonPath('hidden', 1)
        ->assertDontSee('Ghost');
    $this->actingAs($hidden)->getJson('/chat/ooc/people')->assertJsonPath('people.0.who.name', 'Ghost');
    $this->actingAs($staff)->getJson('/chat/ooc/people')->assertJsonPath('people.0.who.name', 'Ghost')->assertJsonPath('people.0.hidden', true);
});

test('people drop off when they leave or stop checking in', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();

    $this->actingAs($a)->postJson('/chat/ooc/presence', ['as' => 'account']);
    $this->actingAs($b)->postJson('/chat/ooc/presence', ['as' => 'account']);
    $this->actingAs($a)->postJson('/chat/ooc/leave');
    $this->actingAs($b)->getJson('/chat/ooc/people')->assertJsonCount(1, 'people');

    $this->travel(2)->minutes();
    $this->actingAs($a)->getJson('/chat/ooc/people')->assertJsonCount(0, 'people');
});

test('nobody can check in as a character that isn\'t theirs; they show as their account', function () {
    $member = User::factory()->create(['name' => 'Wren']);
    $other = Character::factory()->create();

    $this->actingAs($member)->postJson('/chat/ooc/presence', ['as' => "c{$other->id}"])->assertOk();
    $this->actingAs($member)->getJson('/chat/ooc/people')->assertJsonPath('people.0.who.name', 'Wren');
});
