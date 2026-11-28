<?php

use App\Enums\CharacterStatus;
use App\Enums\Permission;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use App\Rules\SpeechColour;
use App\Support\Contrast;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

test('a login owns many characters', function () {
    $user = User::factory()->create();
    Character::factory()->count(3)->for($user, 'owner')->create();

    expect($user->characters)->toHaveCount(3);
});

test('a character name is built from first and last name, tidied', function () {
    $character = Character::factory()->create(['first_name' => '  Laszlo ', 'last_name' => 'Kádár  ']);

    expect($character->name)->toBe('Laszlo Kádár')
        ->and($character->name_key)->toBe('laszlo kádár');

    $single = Character::factory()->create(['first_name' => 'Eidolon', 'last_name' => null]);
    expect($single->name)->toBe('Eidolon');
});

test('full character names are unique ignoring capitals, but first or last names may repeat', function () {
    Character::factory()->create(['first_name' => 'Anna', 'last_name' => 'Petrova']);

    expect(Character::nameTaken('anna  PETROVA'))->toBeTrue()
        ->and(Character::nameTaken('Anna Ivanova'))->toBeFalse();

    Character::factory()->create(['first_name' => 'Anna', 'last_name' => 'Ivanova']);
    Character::factory()->create(['first_name' => 'Olga', 'last_name' => 'Petrova']);

    expect(fn () => Character::factory()->create(['first_name' => 'ANNA', 'last_name' => 'petrova']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('characters can keep an imported id', function () {
    $character = Character::factory()->make();
    $character->id = 4242;
    $character->save();

    expect(Character::find(4242))->not->toBeNull();
});

test('forum post-as lists own approved characters and shared NPCs', function () {
    $user = User::factory()->create();
    $mine = Character::factory()->for($user, 'owner')->create();
    Character::factory()->for($user, 'owner')->status(CharacterStatus::Retired)->create();
    Character::factory()->for($user, 'owner')->status(CharacterStatus::Pending)->create();
    Character::factory()->create(); // someone else's
    $shared = Character::factory()->shared()->create();

    expect(Character::forumPostAsFor($user)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$mine->id, $shared->id])->sort()->values()->all());
});

test('shared NPCs never appear in chat speak-as', function () {
    $user = User::factory()->create();
    $mine = Character::factory()->for($user, 'owner')->create();
    Character::factory()->shared()->create();

    expect(Character::chatSpeakAsFor($user)->pluck('id')->all())->toBe([$mine->id]);
});

test('logins waiting for approval cannot post or speak as anyone', function () {
    $user = User::factory()->pending()->create();
    Character::factory()->for($user, 'owner')->create();
    Character::factory()->shared()->create();

    expect(Character::forumPostAsFor($user)->count())->toBe(0)
        ->and(Character::chatSpeakAsFor($user)->count())->toBe(0);
});

test('Staff and Wiki editors exist as built-in groups with permissions', function () {
    expect(Group::staff()->is_builtin)->toBeTrue()
        ->and(Group::staff()->permissions()->all())->toContain(Permission::ApproveAccounts, Permission::ApproveCharacters)
        ->and(Group::wikiEditors()->permissions()->all())->toBe([Permission::EditWiki]);
});

test('permissions come from groups', function () {
    $editor = User::factory()->create();
    Group::wikiEditors()->members()->attach($editor);

    expect($editor->hasPermission(Permission::EditWiki))->toBeTrue()
        ->and($editor->hasPermission(Permission::ApproveAccounts))->toBeFalse()
        ->and(Gate::forUser($editor)->allows(Permission::EditWiki->value))->toBeTrue()
        ->and(Gate::forUser($editor)->allows(Permission::EditSitePages->value))->toBeFalse();
});

test('admins have every permission; staff membership makes a login staff', function () {
    $admin = User::factory()->admin()->create();
    $staffer = User::factory()->create();
    Group::staff()->members()->attach($staffer);
    $member = User::factory()->create();

    expect($admin->isStaff())->toBeTrue()
        ->and(Gate::forUser($admin)->allows(Permission::ManageGroups->value))->toBeTrue()
        ->and($staffer->isStaff())->toBeTrue()
        ->and(Gate::forUser($staffer)->allows(Permission::ManageGroups->value))->toBeFalse()
        ->and($member->isStaff())->toBeFalse();
});

test('groups can be granted and revoked permissions', function () {
    $group = Group::factory()->create();
    $group->grant(Permission::EditSitePages, Permission::EditWiki);
    $group->revoke(Permission::EditWiki);

    expect($group->permissions()->all())->toBe([Permission::EditSitePages]);
});

test('account names are unique ignoring capitals', function () {
    User::factory()->create(['name' => 'Ascendant']);

    expect(User::findByName('ASCENDANT'))->not->toBeNull()
        ->and(fn () => User::factory()->create(['name' => 'ascendant']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('members can rename their account once a month', function () {
    $user = User::factory()->create(['name' => 'Firstname']);

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Second', 'email' => $user->email])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->name)->toBe('Second')
        ->and($user->fresh()->name_changed_at)->not->toBeNull();

    $this->actingAs($user->fresh())->patch(route('profile.update'), ['name' => 'Third', 'email' => $user->email])
        ->assertSessionHasErrors('name');

    $this->travel(32)->days();

    $this->actingAs($user->fresh())->patch(route('profile.update'), ['name' => 'Third', 'email' => $user->email])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->name)->toBe('Third');
});

test('changing only the capitals of an account name is not a rename', function () {
    $user = User::factory()->create(['name' => 'nightowl', 'name_changed_at' => now()]);

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'NightOwl', 'email' => $user->email])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->name)->toBe('NightOwl');
});

test('account names must be unique and use allowed characters', function () {
    User::factory()->create(['name' => 'Taken']);
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'TAKEN', 'email' => $user->email])
        ->assertSessionHasErrors('name');
    $this->actingAs($user)->patch(route('profile.update'), ['name' => '<script>', 'email' => $user->email])
        ->assertSessionHasErrors('name');
});

test('speech colours are names or hex codes; contrast is measured but not enforced', function () {
    expect(Contrast::readableIn('#FF7A45', 'dark'))->toBeTrue()
        ->and(Contrast::readableIn('#FF7A45', 'light'))->toBeFalse()
        ->and(Contrast::readableIn('#B3300A', 'light'))->toBeTrue()
        ->and(round(Contrast::ratio('#000000', '#FFFFFF'), 1))->toBe(21.0);

    $passes = fn (string $colour) => Validator::make(
        ['colour' => $colour],
        ['colour' => [new SpeechColour]],
    )->passes();

    expect($passes('#1A1B1D'))->toBeTrue()
        ->and($passes('#5ad'))->toBeTrue()
        ->and($passes('lightgreen'))->toBeTrue()
        ->and($passes('#5adx'))->toBeFalse()
        ->and($passes('notacolour'))->toBeFalse()
        ->and(Contrast::readableIn('lightgreen', 'dark'))->toBeTrue()
        ->and(Contrast::readableIn('lightgreen', 'light'))->toBeFalse();
});

test('characters return the speech colour for the reader\'s mode', function () {
    $character = Character::factory()->create([
        'speech_color_light' => '#7A1F5C',
        'speech_color_dark' => '#F2A1D8',
    ]);

    expect($character->speechColour('light'))->toBe('#7A1F5C')
        ->and($character->speechColour('dark'))->toBe('#F2A1D8');
});
