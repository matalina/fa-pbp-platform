<?php

use App\Enums\ApprovalStatus;
use App\Models\Group;
use App\Models\User;
use App\Notifications\AccountApproved;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

function signUpData(array $overrides = []): array
{
    return [
        'name' => 'Night Owl',
        'email' => 'Owl@Example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'birthdate' => now()->subYears(20)->toDateString(),
        'rules' => '1',
        'terms' => '1',
        'homepage' => '',
        ...$overrides,
    ];
}

test('registration screen can be rendered', function () {
    $this->get(route('register'))->assertOk();
});

test('new members can sign up and are sent to confirm their email', function () {
    Notification::fake();

    $this->post(route('register.store'), signUpData())
        ->assertRedirect(route('verification.notice'));

    $this->assertAuthenticated();

    $user = User::sole();
    expect($user->name)->toBe('Night Owl')
        ->and($user->email)->toBe('owl@example.com')
        ->and($user->approval_status)->toBe(ApprovalStatus::Pending)
        ->and($user->birthdate->toDateString())->toBe(now()->subYears(20)->toDateString())
        ->and($user->rules_version)->toBe(config('fa.agreements.rules_version'))
        ->and($user->rules_accepted_at)->not->toBeNull()
        ->and($user->terms_version)->toBe(config('fa.agreements.terms_version'))
        ->and($user->terms_accepted_at)->not->toBeNull()
        ->and($user->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('members must be 13 or older', function () {
    $this->post(route('register.store'), signUpData([
        'birthdate' => now()->subYears(13)->addDay()->toDateString(),
    ]))->assertSessionHasErrors('birthdate');

    $this->post(route('register.store'), signUpData([
        'birthdate' => now()->subYears(13)->toDateString(),
    ]))->assertSessionHasNoErrors();
});

test('the rules and terms must each be ticked', function (string $box) {
    $this->post(route('register.store'), signUpData([$box => null]))
        ->assertSessionHasErrors($box);

    $this->assertGuest();
})->with(['rules', 'terms']);

test('a filled-in trap field blocks the sign-up', function () {
    $this->post(route('register.store'), signUpData(['homepage' => 'http://spam.example']))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(0);
});

test('sign-ups are limited per address per hour', function () {
    config(['fa.signup.per_ip_per_hour' => 2]);

    foreach (['one', 'two'] as $name) {
        $this->post(route('register.store'), signUpData(['name' => $name, 'email' => "{$name}@example.com"]));
        auth()->logout();
    }

    $this->post(route('register.store'), signUpData(['name' => 'three', 'email' => 'three@example.com']))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(2);
});

test('usernames are unique ignoring capitals', function () {
    User::factory()->create(['name' => 'Night Owl']);

    $this->post(route('register.store'), signUpData(['name' => 'NIGHT OWL']))
        ->assertSessionHasErrors('name');
});

test('members can log in with their username or their email', function (string $identifier) {
    $user = User::factory()->create(['name' => 'Night Owl', 'email' => 'owl@example.com']);

    $this->post(route('login.store'), ['login' => $identifier, 'password' => 'password']);

    $this->assertAuthenticatedAs($user);
})->with(['night owl', 'Night Owl', 'OWL@example.com']);

test('a waiting account can log in but is stopped from public actions', function () {
    Route::middleware(['web', 'auth', 'approved'])->get('/_test/post', fn () => 'posted');

    $waiting = User::factory()->pending()->create();
    $approved = User::factory()->create();

    $this->actingAs($waiting)->get('/_test/post')->assertForbidden();
    $this->actingAs($approved)->get('/_test/post')->assertOk();
});

test('waiting members see a notice', function () {
    $this->actingAs(User::factory()->pending()->create())
        ->get('/')
        ->assertInertia(fn ($page) => $page->where('auth.user.approval_status', 'pending'));
});

function staffWithTwoFactor(): User
{
    $staff = User::factory()->withTwoFactor()->create();
    Group::staff()->members()->attach($staff);

    return $staff;
}

test('staff see confirmed sign-ups in the approval queue', function () {
    $waiting = User::factory()->pending()->create(['birthdate' => now()->subYears(30)]);
    User::factory()->pending()->unverified()->create();
    User::factory()->create();

    $this->actingAs(staffWithTwoFactor())->get('/staff/approvals')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('staff/Approvals')
            ->has('accounts', 1)
            ->where('accounts.0.id', $waiting->id)
            ->where('accounts.0.age', 30));
});

test('members without the permission cannot open the queue', function () {
    $this->actingAs(User::factory()->withTwoFactor()->create())->get('/staff/approvals')->assertForbidden();
});

test('staff must turn on two-factor login before using staff tools', function () {
    $staff = User::factory()->create();
    Group::staff()->members()->attach($staff);

    $this->actingAs($staff)->get('/staff/approvals')->assertRedirect(route('security.edit'));
});

test('approving an account gives full rights and emails the member', function () {
    Notification::fake();
    $staff = staffWithTwoFactor();
    $waiting = User::factory()->pending()->create();

    $this->actingAs($staff)->post("/staff/approvals/{$waiting->id}/approve")->assertRedirect();

    $waiting->refresh();
    expect($waiting->approval_status)->toBe(ApprovalStatus::Approved)
        ->and($waiting->approved_by)->toBe($staff->id)
        ->and($waiting->approved_at)->not->toBeNull();

    Notification::assertSentTo($waiting, AccountApproved::class);
});

test('rejecting an account keeps an optional note for the member', function () {
    $waiting = User::factory()->pending()->create();

    $this->actingAs(staffWithTwoFactor())
        ->post("/staff/approvals/{$waiting->id}/reject", ['note' => 'Please read the rules first.'])
        ->assertRedirect();

    expect($waiting->fresh()->approval_status)->toBe(ApprovalStatus::Rejected)
        ->and($waiting->fresh()->approval_note)->toBe('Please read the rules first.');
});

test('stale sign-ups are cleaned up after 30 days', function () {
    $unconfirmedOld = User::factory()->pending()->unverified()->create(['created_at' => now()->subDays(31)]);
    $unconfirmedNew = User::factory()->pending()->unverified()->create(['created_at' => now()->subDays(5)]);
    $waitingOld = User::factory()->pending()->create(['created_at' => now()->subDays(31)]);
    $rejectedOld = User::factory()->create(['approval_status' => ApprovalStatus::Rejected, 'created_at' => now()->subDays(40)]);
    $approvedOld = User::factory()->create(['created_at' => now()->subYears(5)]);

    $this->artisan('fa:prune-signups')->assertSuccessful();

    expect(User::pluck('id')->sort()->values()->all())
        ->toBe(collect([$unconfirmedNew->id, $approvedOld->id])->sort()->values()->all());

});
