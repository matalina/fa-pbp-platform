<?php

use App\Enums\CharacterStatus;
use App\Formatting\PostFormatter;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\Forum;
use App\Models\Post;
use App\Models\ProfileOption;
use App\Models\Thread;
use App\Models\Upload;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a member saves a new character as a draft with every field', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/characters', profileData())->assertSessionHasNoErrors();

    $character = Character::where('name', 'Nikolai Brandon')->firstOrFail();

    expect($character->status)->toBe(CharacterStatus::Draft)
        ->and($character->user_id)->toBe($user->id)
        ->and($character->potential_strength)->toBe(42)
        ->and($character->gods->first()->label())->toBe('Hades (Greek)')
        ->and($character->otherLives->first()->label())->toBe('Jole (2nd Age)')
        ->and($character->options->pluck('name')->all())->toBe(['Prophet', 'CCD'])
        ->and($character->events)->toHaveCount(0);
});

test('pending accounts can start a draft but not submit it', function () {
    $user = User::factory()->pending()->create();

    $this->actingAs($user)->post('/characters', profileData())->assertSessionHasNoErrors();
    $character = Character::where('name', 'Nikolai Brandon')->firstOrFail();

    $this->actingAs($user)->post("/characters/{$character->id}/submit")->assertSessionHasErrors('status');
    expect($character->refresh()->status)->toBe(CharacterStatus::Draft);
});

test('full names are unique ignoring capitals, but first names may repeat', function () {
    Character::factory()->create(['first_name' => 'Nikolai', 'last_name' => 'Brandon']);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/characters', profileData(['last_name' => 'BRANDON']))
        ->assertSessionHasErrors('first_name');
    $this->actingAs($user)->post('/characters', profileData(['last_name' => 'Volkov']))
        ->assertSessionHasNoErrors();
});

test('speech colours take names and short codes; low contrast is only a warning', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/characters', profileData(['speech_color_dark' => 'not-a-colour']))
        ->assertSessionHasErrors('speech_color_dark');
    $this->actingAs($user)->post('/characters', profileData(['speech_color_dark' => 'LightGreen', 'speech_color_light' => '#5ad']))
        ->assertSessionHasNoErrors();

    $character = Character::where('name', 'Nikolai Brandon')->firstOrFail();
    expect($character->speech_color_dark)->toBe('lightgreen')
        ->and($character->speech_color_light)->toBe('#5AD');
});

test('one speech colour serves both modes unless a light-mode one is set', function () {
    $character = Character::factory()->create(['speech_color_dark' => 'lightgreen', 'speech_color_light' => null]);

    expect($character->speechColour('light'))->toBe('lightgreen')
        ->and(app(PostFormatter::class)->renderText('[speech]Hi[/speech]', $character->id))
        ->toContain('--fa-cl:lightgreen;--fa-cd:lightgreen');
});

test('an avatar must be one of your own image uploads', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $mine = Upload::create(['user_id' => $user->id, 'path' => 'u/a.png', 'original_name' => 'a.png', 'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('a', 64)]);
    $theirs = Upload::create(['user_id' => $other->id, 'path' => 'u/b.png', 'original_name' => 'b.png', 'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('b', 64)]);

    $this->actingAs($user)->post('/characters', profileData(['avatar' => $theirs->url()]))->assertSessionHasErrors('avatar');
    $this->actingAs($user)->post('/characters', profileData(['avatar' => '/storage/nope.png']))->assertSessionHasErrors('avatar');
    $this->actingAs($user)->post('/characters', profileData(['avatar' => $mine->url()]))->assertSessionHasNoErrors();

    expect(Character::where('name', 'Nikolai Brandon')->value('avatar'))->toBe('/storage/u/a.png');
});

test('drafts are private to their owner and staff; approved profiles are public', function () {
    $owner = User::factory()->create();
    $draft = Character::factory()->for($owner, 'owner')->status(CharacterStatus::Draft)->create();
    $approved = Character::factory()->for($owner, 'owner')->create();

    $this->get($draft->url())->assertNotFound();
    $this->actingAs(User::factory()->create())->get($draft->url())->assertNotFound();
    $this->actingAs($owner)->get($draft->url())->assertOk();
    $this->actingAs(User::factory()->staff()->create())->get($draft->url())->assertOk();

    auth()->logout();
    $this->get($approved->url())->assertOk();
});

test('visitors never see who owns a character; members do', function () {
    $owner = User::factory()->create(['name' => 'ian']);
    $character = Character::factory()->for($owner, 'owner')->create();

    $this->get($character->url())->assertInertia(fn (Assert $page) => $page
        ->component('characters/Show')->where('character.owner', null));
    $this->get('/characters')->assertInertia(fn (Assert $page) => $page
        ->where('characters.0.owner', null));

    $this->actingAs(User::factory()->create())->get($character->url())
        ->assertInertia(fn (Assert $page) => $page->where('character.owner.name', 'ian'));
});

test('old slugs redirect to the current address', function () {
    $character = Character::factory()->create(['first_name' => 'Thalia', 'last_name' => 'Milton']);

    $this->get("/characters/{$character->id}")->assertRedirect("/characters/{$character->id}/thalia-milton");
    $this->get("/characters/{$character->id}/old-name")->assertRedirect("/characters/{$character->id}/thalia-milton");
});

test('the story lists every visible thread the character posted in, linking to their first post', function () {
    $character = Character::factory()->create();
    $forum = Forum::factory()->ic()->create();
    $hidden = Forum::factory()->membersOnly()->create();

    $early = Thread::factory()->for($forum)->create(['subject' => 'First scene']);
    $first = Post::factory()->for($early)->create(['character_id' => $character->id, 'created_at' => now()->subDays(10)]);
    Post::factory()->for($early)->create(['character_id' => $character->id, 'created_at' => now()->subDays(9)]);

    $late = Thread::factory()->for($forum)->create(['subject' => 'Second scene']);
    Post::factory()->for($late)->create(['character_id' => $character->id, 'created_at' => now()->subDay()]);

    $nsfw = Thread::factory()->for($forum)->create(['subject' => 'Grown-up scene', 'is_nsfw' => true]);
    Post::factory()->for($nsfw)->create(['character_id' => $character->id]);

    $private = Thread::factory()->for($hidden)->create(['subject' => 'Members scene']);
    Post::factory()->for($private)->create(['character_id' => $character->id]);

    $this->get($character->url().'?tab=story')->assertInertia(fn (Assert $page) => $page
        ->where('tab', 'story')
        ->has('story', 2)
        ->where('story.0.subject', 'First scene')
        ->where('story.0.url', $first->url())
        ->where('story.0.posts', 2)
        ->where('story.1.subject', 'Second scene'));

    $adult = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $this->actingAs($adult)->get($character->url())->assertInertia(fn (Assert $page) => $page->has('story', 4));
});

test('editing an approved character needs no approval but every change is logged', function () {
    $owner = User::factory()->create();
    $character = Character::factory()->for($owner, 'owner')->create(['first_name' => 'Nikolai', 'last_name' => 'Brandon', 'occupation' => 'Guard']);

    $this->actingAs($owner)->put("/characters/{$character->id}", profileData(['occupation' => 'Bodyguard']))
        ->assertSessionHasNoErrors();

    $character->refresh();
    $event = $character->events()->first();

    expect($character->status)->toBe(CharacterStatus::Approved)
        ->and($event->action)->toBe(CharacterEvent::EDITED)
        ->and($event->user_id)->toBe($owner->id)
        ->and($event->changes['occupation'])->toBe(['Guard', 'Bodyguard'])
        ->and($event->changes['gods'])->toBe([null, 'Hades (Greek)']);
});

test('members cannot edit other members’ characters', function () {
    $character = Character::factory()->create();

    $this->actingAs(User::factory()->create())->put("/characters/{$character->id}", profileData())->assertForbidden();
});

test('retiring is a toggle that leaves and rejoins the post-as menu without approval', function () {
    $owner = User::factory()->create();
    $character = Character::factory()->for($owner, 'owner')->create();

    $this->actingAs($owner)->post("/characters/{$character->id}/retire")->assertRedirect();
    expect($character->refresh()->status)->toBe(CharacterStatus::Retired)
        ->and(Character::forumPostAsFor($owner)->pluck('id')->all())->not->toContain($character->id);

    $this->actingAs($owner)->post("/characters/{$character->id}/retire");
    expect($character->refresh()->status)->toBe(CharacterStatus::Approved)
        ->and($character->events()->pluck('action')->all())->toBe(['reactivated', 'retired']);
});

test('the profile form warns about gods other characters already claim', function () {
    $other = Character::factory()->create(['first_name' => 'Hel', 'last_name' => 'Lokisdottir', 'is_reborn' => true]);
    $other->gods()->create(['god' => 'Hades', 'pantheon' => 'Greek']);
    $draft = Character::factory()->status(CharacterStatus::Draft)->create(['is_reborn' => true]);
    $draft->gods()->create(['god' => 'Zeus', 'pantheon' => 'Greek']);

    $this->actingAs(User::factory()->create())->get('/characters/new')
        ->assertInertia(fn (Assert $page) => $page
            ->component('characters/Edit')
            ->has('claimedGods', 1)
            ->where('claimedGods.0.key', 'hades|greek')
            ->where('claimedGods.0.character', 'Hel Lokisdottir'));
});

test('the character list shows approved characters and can search', function () {
    Character::factory()->create(['first_name' => 'Thalia', 'last_name' => 'Milton']);
    Character::factory()->create(['first_name' => 'Nadia', 'last_name' => 'Sokolov']);
    Character::factory()->status(CharacterStatus::Draft)->create(['first_name' => 'Secret', 'last_name' => 'Draft']);
    Character::factory()->status(CharacterStatus::Retired)->create(['first_name' => 'Old', 'last_name' => 'Hand']);

    $this->get('/characters')->assertInertia(fn (Assert $page) => $page->where('pagination.total', 2));
    $this->get('/characters?show=all')->assertInertia(fn (Assert $page) => $page->where('pagination.total', 3));
    $this->get('/characters?q=thal')->assertInertia(fn (Assert $page) => $page
        ->where('pagination.total', 1)->where('characters.0.name', 'Thalia Milton'));
});

test('staff manage the loyalty and talent lists', function () {
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post('/staff/profile-lists', ['kind' => 'talent', 'name' => 'Earth Singer'])->assertSessionHasNoErrors();
    $this->actingAs($staff)->post('/staff/profile-lists', ['kind' => 'talent', 'name' => 'earth singer'])->assertSessionHasErrors('name');

    $option = ProfileOption::findByName('talent', 'Earth Singer');
    $this->actingAs($staff)->put("/staff/profile-lists/{$option->id}", ['name' => 'Earth Singing']);
    expect($option->refresh()->name)->toBe('Earth Singing');

    $this->actingAs(User::factory()->create())->get('/staff/profile-lists')->assertForbidden();
});

test('secrets are seen and edited by the owner only', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post('/characters', profileData(['secrets' => 'Is secretly a Darkfriend.']))->assertSessionHasNoErrors();
    $character = Character::where('name', 'Nikolai Brandon')->firstOrFail();
    $character->forceFill(['status' => CharacterStatus::Approved])->save();

    expect($character->refresh()->secrets)->toBe('Is secretly a Darkfriend.');

    $this->actingAs($owner)->get($character->url())->assertInertia(fn (Assert $page) => $page
        ->where('character.secrets', 'Is secretly a Darkfriend.')->where('character.canSeeSecrets', true));
    $this->actingAs($owner)->get("/characters/{$character->id}/edit")->assertInertia(fn (Assert $page) => $page
        ->where('form.secrets', 'Is secretly a Darkfriend.'));

    $staff = User::factory()->staff()->create();
    $this->actingAs($staff)->get($character->url())->assertInertia(fn (Assert $page) => $page->where('character.secrets', null));
    $this->actingAs($staff)->get("/characters/{$character->id}/edit")->assertInertia(fn (Assert $page) => $page->missing('form.secrets'));
    $this->actingAs(User::factory()->create())->get($character->url())->assertInertia(fn (Assert $page) => $page->where('character.secrets', null));
    auth()->logout();
    $this->get($character->url())->assertInertia(fn (Assert $page) => $page->where('character.secrets', null));

    // Staff edits can't change them, and changes never reach the history.
    $this->actingAs($staff)->put("/characters/{$character->id}", profileData(['secrets' => 'Overwritten']));
    $this->actingAs($owner)->put("/characters/{$character->id}", profileData(['secrets' => 'A new secret']));
    expect($character->refresh()->secrets)->toBe('A new secret')
        ->and(json_encode($character->events()->pluck('changes')))->not->toContain('secret');
});
