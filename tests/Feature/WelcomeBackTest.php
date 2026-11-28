<?php

use App\Models\Character;
use App\Models\ClaimRequest;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/** A login from the MyBB import: no birthdate or agreements yet. */
function returningMember(array $attributes = []): User
{
    return User::factory()->create([
        'mybb_uid' => fake()->unique()->numberBetween(1000, 9999),
        'birthdate' => null,
        'rules_version' => null,
        'terms_version' => null,
        ...$attributes,
    ]);
}

/** An old one-character login nobody has used on the new site, with an old MyBB password. */
function unusedOldLogin(string $name, string $password): Character
{
    $salt = 'salty';
    $login = User::factory()->create([
        'name' => $name, 'mybb_uid' => fake()->unique()->numberBetween(10000, 99999),
        'password' => null, 'email' => strtolower($name).'@old.example.test',
    ]);

    return Character::factory()->for($login, 'owner')->create([
        'first_name' => $name, 'last_name' => null,
        'legacy_password' => md5(md5($salt).md5($password)), 'legacy_salt' => $salt, 'legacy_password_type' => 'mybb',
    ]);
}

test('returning members are sent to the Welcome back page until the required step is done', function () {
    $member = returningMember();

    $this->actingAs($member)->get('/forums')->assertRedirect('/welcome');
    $this->actingAs($member)->get('/welcome')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('WelcomeBack')->where('required.done', false));
    $this->actingAs($member)->get('/rules')->assertOk();

    $this->actingAs($member)->post('/welcome/required', ['birthdate' => '1990-05-01', 'rules' => '1', 'terms' => '1'])
        ->assertSessionHasNoErrors();

    $member->refresh();
    expect($member->birthdate->toDateString())->toBe('1990-05-01')
        ->and($member->rules_version)->toBe(config('fa.agreements.rules_version'))
        ->and($member->terms_accepted_at)->not->toBeNull();

    $this->actingAs($member)->get('/forums')->assertOk();
});

test('new members and finished ones are never redirected', function () {
    $this->actingAs(User::factory()->create())->get('/forums')->assertOk();
    $this->actingAs(returningMember(['welcomed_at' => now(), 'birthdate' => '1990-01-01', 'rules_version' => 'x', 'terms_version' => 'x']))
        ->get('/forums')->assertOk();
});

test('both agreements are required, and the birthdate keeps the minimum age', function () {
    $member = returningMember();

    $this->actingAs($member)->post('/welcome/required', ['birthdate' => '1990-05-01', 'rules' => '1'])
        ->assertSessionHasErrors('terms');
    $this->actingAs($member)->post('/welcome/required', ['birthdate' => now()->subYears(10)->toDateString(), 'rules' => '1', 'terms' => '1'])
        ->assertSessionHasErrors('birthdate');
    $this->actingAs($member)->post('/welcome/finish')->assertSessionHasErrors('rules');
});

test('choosing the account name starts the monthly rename clock', function () {
    $member = returningMember(['name' => 'Old Main']);
    User::factory()->create(['name' => 'Taken']);

    $this->actingAs($member)->post('/welcome/name', ['name' => 'Taken'])->assertSessionHasErrors('name');
    $this->actingAs($member)->post('/welcome/name', ['name' => 'ian'])->assertSessionHasNoErrors();

    expect($member->refresh()->name)->toBe('ian')
        ->and($member->canRenameAccount())->toBeFalse();
});

test('a missing character is claimed with the old account’s name and password', function () {
    $member = returningMember();
    $character = unusedOldLogin('Loner', 'secret');
    $old = $character->owner;
    $old->groups()->attach(Group::wikiEditors()->id);
    $thread = Thread::factory()->for($old)->create();
    Post::factory()->for($thread)->create(['user_id' => $old->id, 'character_id' => $character->id]);
    Post::factory()->for($thread)->create(['user_id' => $old->id]);
    DB::table('thread_subscriptions')->insert(['user_id' => $old->id, 'thread_id' => $thread->id, 'subscribed' => true]);

    $this->actingAs($member)->post('/welcome/claim', ['claim_name' => 'Loner', 'claim_password' => 'wrong'])
        ->assertSessionHasErrors('claim_name');
    $this->actingAs($member)->post('/welcome/claim', ['claim_name' => 'loner', 'claim_password' => 'secret'])
        ->assertSessionHasNoErrors();

    expect($character->refresh()->user_id)->toBe($member->id)
        ->and(Post::where('user_id', $member->id)->count())->toBe(2)
        ->and($thread->refresh()->user_id)->toBe($member->id)
        ->and(DB::table('thread_subscriptions')->where('user_id', $member->id)->count())->toBe(1)
        ->and($member->refresh()->inGroup('wiki-editors'))->toBeTrue()
        ->and($old->refresh()->merged_into_id)->toBe($member->id)
        ->and($old->email)->toBeNull()
        ->and($character->events()->first()->action)->toBe('claimed');

    // The old login can't sign in, and its page now leads to the member's.
    auth()->logout();
    $this->post('/login', ['login' => 'Loner', 'password' => 'secret']);
    $this->assertGuest();
    $this->get("/members/{$old->id}/loner")->assertRedirect($member->profileUrl());
});

test('claims are refused for logins someone uses or that hold more characters', function () {
    $member = returningMember();
    $used = unusedOldLogin('Used One', 'secret');
    $used->owner->forceFill(['password' => bcrypt('new')])->save();
    $grouped = unusedOldLogin('Grouped', 'secret');
    Character::factory()->for($grouped->owner, 'owner')->create();

    $this->actingAs($member)->post('/welcome/claim', ['claim_name' => 'Used One', 'claim_password' => 'secret'])
        ->assertSessionHasErrors(['claim_name' => 'Someone already uses the login this character is on. Ask staff to move it.']);
    $this->actingAs($member)->post('/welcome/claim', ['claim_name' => 'Grouped', 'claim_password' => 'secret'])
        ->assertSessionHasErrors(['claim_name' => 'That old login holds more than one character. Ask staff to move it.']);

    expect($used->refresh()->user_id)->not->toBe($member->id);
});

test('a member who lost the password asks staff, who move the character', function () {
    $member = returningMember(['birthdate' => '1990-01-01', 'rules_version' => 'x', 'terms_version' => 'x']);
    $character = unusedOldLogin('Forgotten', 'whatever');
    Character::factory()->for($character->owner, 'owner')->create();
    $staff = User::factory()->staff()->create();

    $this->actingAs($member)->post('/welcome/claim-request', ['character_name' => 'Forgotten', 'note' => 'It was mine in 2015.'])
        ->assertSessionHasNoErrors();
    $request = ClaimRequest::firstOrFail();

    $this->actingAs($staff)->get('/staff/approvals')->assertInertia(fn (Assert $page) => $page
        ->has('claims', 1)
        ->where('claims.0.found.id', $character->id)
        ->where('claims.0.found.wholeLogin', false)
        ->where('staff.pendingApprovals', 1));

    $this->actingAs($staff)->post("/staff/approvals/claims/{$request->id}/move", ['character_id' => $character->id])
        ->assertRedirect();

    expect($character->refresh()->user_id)->toBe($member->id)
        ->and($request->refresh()->status)->toBe('done')
        ->and($character->owner->merged_into_id)->toBeNull();
});

test('speech colours and settings are saved from the page, and finishing stops it opening', function () {
    $member = returningMember(['birthdate' => '1990-01-01', 'rules_version' => 'x', 'terms_version' => 'x']);
    $character = Character::factory()->for($member, 'owner')->create();

    $this->actingAs($member)->post("/welcome/colours/{$character->id}", ['speech_color_light' => '#7a1f00', 'speech_color_dark' => '#202020'])
        ->assertSessionHasErrors('speech_color_dark');
    $this->actingAs($member)->post("/welcome/colours/{$character->id}", ['speech_color_light' => '#7a1f00', 'speech_color_dark' => '#FF9966'])
        ->assertSessionHasNoErrors();
    expect($character->refresh()->speech_color_light)->toBe('#7A1F00');

    $this->actingAs($member)->post('/welcome/colours/'.Character::factory()->create()->id, [])->assertForbidden();

    $this->actingAs($member)->post('/welcome/settings', ['timezone' => 'Europe/Moscow', 'appearance' => 'light', 'subscribe_on_post' => true]);
    expect($member->refresh())->timezone->toBe('Europe/Moscow')->appearance->toBe('light')->subscribe_on_post->toBeTrue();

    $this->actingAs($member)->get('/welcome')->assertInertia(fn (Assert $page) => $page
        ->where('characters.0.missing', ['Age', 'Origin', 'Occupation', 'Physical description', 'Psychological description', 'Powers and supernatural abilities']));

    $this->actingAs($member)->post('/welcome/finish')->assertRedirect('/');
    expect($member->refresh()->welcomed_at)->not->toBeNull()
        ->and(Forum::count())->toBe(0);
});
