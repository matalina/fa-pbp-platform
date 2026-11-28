<?php

use App\Enums\CharacterStatus;
use App\Models\Character;
use App\Models\ProfileOption;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function statCharacter(string $first, string $last, array $attributes = [], CharacterStatus $status = CharacterStatus::Approved): Character
{
    $character = Character::factory()->status($status)
        ->for(User::factory()->create(['name' => "{$first}'s player"]), 'owner')
        ->create(['first_name' => $first, 'last_name' => $last, ...$attributes]);

    return $character;
}

test('the statistics page is built from approved and retired profiles', function () {
    $nikolai = statCharacter('Nikolai', 'Brandon', ['is_channeler' => true, 'potential_strength' => 42, 'is_reborn' => true]);
    $nikolai->gods()->create(['god' => 'Hades', 'pantheon' => 'Greek']);
    $nikolai->otherLives()->create(['name' => 'Jole', 'age_label' => '2nd Age']);
    $nikolai->options()->attach(ProfileOption::findByName('loyalty', 'CCD')->id, ['detail' => 'Ascendancy', 'position' => 0]);
    $nikolai->update(['talents_other' => "Ta'veren, Delving"]);

    statCharacter('Old', 'Soldier', ['is_deceased' => true], CharacterStatus::Retired);
    statCharacter('Secret', 'Draft', [], CharacterStatus::Draft);
    statCharacter('Waiting', 'Pending', [], CharacterStatus::Pending);

    $this->get('/characters/statistics')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('characters/Statistics')
        ->has('rows', 2)
        ->where('showOwners', false)
        ->where('rows.0.name', 'Nikolai Brandon')
        ->where('rows.0.potential', 42)
        ->where('rows.0.gods', ['Hades (Greek)'])
        ->where('rows.0.otherLives', ['Jole (2nd Age)'])
        ->where('rows.0.talents', ["Ta'veren", 'Delving'])
        ->where('rows.0.loyalties', ['CCD (Ascendancy)'])
        ->where('rows.0.owner', null)
        ->where('rows.1.isDeceased', true));
});

test('members see who plays each character on both pages', function () {
    $c = statCharacter('Thalia', 'Milton', ['is_reborn' => true]);
    $c->gods()->create(['god' => 'Sothis', 'pantheon' => 'Egyptian']);
    $member = User::factory()->create();

    $this->actingAs($member)->get('/characters/statistics')
        ->assertInertia(fn (Assert $page) => $page->where('showOwners', true)->where('rows.0.owner', "Thalia's player"));
    $this->actingAs($member)->get('/characters/gods')
        ->assertInertia(fn (Assert $page) => $page->where('pantheons.0.gods.0.characters.0.owner', "Thalia's player"));
});

test('claimed gods are grouped by pantheon, then god', function () {
    $a = statCharacter('Thalia', 'Milton', ['is_reborn' => true]);
    $a->gods()->create(['god' => 'Sothis', 'pantheon' => 'Egyptian', 'position' => 0]);
    $a->gods()->create(['god' => 'Lethe', 'pantheon' => 'Greek', 'position' => 1]);
    $b = statCharacter('Nikolai', 'Brandon', ['is_reborn' => true]);
    $b->gods()->create(['god' => 'Hades', 'pantheon' => 'Greek']);
    $c = statCharacter('Second', 'Hades', ['is_reborn' => true]);
    $c->gods()->create(['god' => 'hades', 'pantheon' => 'Greek']);
    $notReborn = statCharacter('Not', 'Reborn', ['is_reborn' => false]);
    $notReborn->gods()->create(['god' => 'Zeus', 'pantheon' => 'Greek']);
    $draft = statCharacter('Draft', 'God', ['is_reborn' => true], CharacterStatus::Draft);
    $draft->gods()->create(['god' => 'Zeus', 'pantheon' => 'Greek']);

    $this->get('/characters/gods')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('characters/Gods')
        ->where('total', 4)
        ->where('pantheons.0.name', 'Egyptian')
        ->where('pantheons.1.name', 'Greek')
        ->has('pantheons.1.gods', 2)
        ->where('pantheons.1.gods.0.name', 'Hades')
        ->has('pantheons.1.gods.0.characters', 2)
        ->where('pantheons.1.gods.0.characters.0.owner', null)
        ->where('pantheons.1.gods.1.name', 'Lethe'));
});
