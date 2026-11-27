<?php

use App\Actions\Accounts\DeleteMember;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function memberWithEverything(): User
{
    $user = User::factory()->withTwoFactor()->create([
        'name' => 'Night Owl',
        'email' => 'owl@example.com',
        'avatar' => 'avatars/owl.png',
        'signature' => '[i]hoot[/i]',
        'timezone' => 'Europe/Moscow',
        'appearance' => 'light',
    ]);
    $user->forceFill([
        'birthdate' => '1990-01-02',
        'rules_version' => 'v1', 'rules_accepted_at' => now(),
        'terms_version' => 'v1', 'terms_accepted_at' => now(),
        'legacy_password' => md5('old'), 'legacy_password_type' => 'homebrew',
        'is_admin' => true, 'bypass_approval' => true,
    ])->save();

    Group::wikiEditors()->members()->attach($user);
    Character::factory()->count(2)->for($user, 'owner')->create(['legacy_password' => md5('charpass'), 'legacy_password_type' => 'homebrew']);
    DB::table('social_accounts')->insert(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => 'g-1', 'email' => 'owl@example.com']);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
    DB::table('password_reset_tokens')->insert(['email' => 'owl@example.com', 'token' => 'hash', 'created_at' => now()]);

    return $user;
}

test('a deleted member keeps their id and characters but loses all personal data', function () {
    $user = memberWithEverything();

    app(DeleteMember::class)->handle($user);
    $user->refresh();

    expect($user->exists)->toBeTrue()
        ->and($user->isDeletedMember())->toBeTrue()
        ->and($user->name)->toBe('Deleted member')
        ->and($user->name_key)->toBeNull()
        ->and($user->email)->toBeNull()
        ->and($user->password)->toBeNull()
        ->and($user->legacy_password)->toBeNull()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->birthdate)->toBeNull()
        ->and($user->rules_version)->toBeNull()
        ->and($user->terms_accepted_at)->toBeNull()
        ->and($user->avatar)->toBeNull()
        ->and($user->signature)->toBeNull()
        ->and($user->timezone)->toBeNull()
        ->and($user->appearance)->toBeNull()
        ->and($user->is_admin)->toBeFalse()
        ->and($user->bypass_approval)->toBeFalse()
        ->and($user->groups()->count())->toBe(0)
        ->and($user->characters()->count())->toBe(2)
        ->and($user->characters()->whereNotNull('legacy_password')->count())->toBe(0)
        ->and(DB::table('social_accounts')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('password_reset_tokens')->where('email', 'owl@example.com')->count())->toBe(0);
});

test('several deleted members can exist side by side', function () {
    app(DeleteMember::class)->handle(User::factory()->create());
    app(DeleteMember::class)->handle(User::factory()->create());

    expect(User::where('name', 'Deleted member')->count())->toBe(2);
});

test('the old name and email are free again', function () {
    $user = memberWithEverything();
    app(DeleteMember::class)->handle($user);

    $other = User::factory()->create(['name' => 'Night Owl', 'email' => 'owl@example.com']);

    expect($other->exists)->toBeTrue();
});

test('a deleted member can never sign in, by any old name or password', function (string $login, string $password) {
    $user = memberWithEverything();
    app(DeleteMember::class)->handle($user);

    $this->post(route('login.store'), ['login' => $login, 'password' => $password]);

    $this->assertGuest();
})->with([
    ['owl@example.com', 'password'],
    ['Night Owl', 'password'],
    ['Deleted member', 'password'],
]);

test('old character passwords cannot sign in to a deleted member', function () {
    $user = memberWithEverything();
    $character = $user->characters()->first();
    app(DeleteMember::class)->handle($user);

    $this->post(route('login.store'), ['login' => $character->name, 'password' => 'charpass']);

    $this->assertGuest();
});

test('members can delete their own account from settings, after confirming their password', function () {
    $user = User::factory()->create(['name' => 'Leaving Soon']);
    Character::factory()->for($user, 'owner')->create();

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh()->isDeletedMember())->toBeTrue()
        ->and($user->fresh()->characters()->count())->toBe(1);
});

test('staff can delete an account by id, name or email from the command line', function (string $by) {
    $user = User::factory()->create(['name' => 'Requested Removal', 'email' => 'removal@example.com']);
    $identifier = match ($by) {
        'id' => (string) $user->id,
        'name' => 'requested removal',
        'email' => 'removal@example.com',
    };

    $this->artisan('fa:delete-member', ['login' => $identifier])
        ->expectsConfirmation('Remove all personal data from this login? This cannot be undone.', 'yes')
        ->assertSuccessful();

    expect($user->fresh()->isDeletedMember())->toBeTrue();
})->with(['id', 'name', 'email']);

test('the command changes nothing if staff say no', function () {
    $user = User::factory()->create();

    $this->artisan('fa:delete-member', ['login' => (string) $user->id])
        ->expectsConfirmation('Remove all personal data from this login? This cannot be undone.', 'no')
        ->assertFailed();

    expect($user->fresh()->isDeletedMember())->toBeFalse();
});

test('deleted members are never shown in the approval queue or offered characters', function () {
    $user = User::factory()->pending()->create();
    Character::factory()->for($user, 'owner')->create();
    app(DeleteMember::class)->handle($user);

    $staff = User::factory()->withTwoFactor()->create();
    Group::staff()->members()->attach($staff);

    $this->actingAs($staff)->get('/staff/approvals')
        ->assertInertia(fn ($page) => $page->has('accounts', 0));
    expect(Character::forumPostAsFor($user->fresh())->count())->toBe(0);
});
