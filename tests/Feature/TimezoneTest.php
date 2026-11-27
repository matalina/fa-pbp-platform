<?php

use App\Models\User;
use App\Support\SiteSettings;
use App\Support\Timezones;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

test('sign-up records the time zone the browser reports', function () {
    $this->post(route('register.store'), [
        'name' => 'Moscow Reader',
        'email' => 'reader@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'birthdate' => now()->subYears(25)->toDateString(),
        'rules' => '1',
        'terms' => '1',
        'timezone' => 'Europe/Moscow',
    ])->assertSessionHasNoErrors();

    expect(User::sole()->timezone)->toBe('Europe/Moscow');
});

test('sign-up rejects an unknown time zone', function () {
    $this->post(route('register.store'), [
        'name' => 'Lost Reader',
        'email' => 'lost@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'birthdate' => now()->subYears(25)->toDateString(),
        'rules' => '1',
        'terms' => '1',
        'timezone' => 'Mars/Olympus_Mons',
    ])->assertSessionHasErrors('timezone');
});

test('members can set their time zone in profile settings', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'timezone' => 'America/Chicago',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->timezone)->toBe('America/Chicago');

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => $user->name,
        'email' => $user->email,
        'timezone' => '',
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->timezone)->toBeNull();
});

test('pages get the reader\'s time zone, or the site default', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('timezone', 'UTC'));

    app(SiteSettings::class)->set('timezone', 'Europe/Moscow');
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('timezone', 'Europe/Moscow'));

    $member = User::factory()->create(['timezone' => 'Asia/Tokyo']);
    $this->actingAs($member)->get('/')->assertInertia(fn (Assert $page) => $page->where('timezone', 'Asia/Tokyo'));
});

test('times are converted into the member\'s zone on the server too', function () {
    $member = User::factory()->make(['timezone' => 'Europe/Moscow']);
    $moment = CarbonImmutable::parse('2067-03-14 12:00:00', 'UTC');

    expect(app(Timezones::class)->localise($moment, $member)->format('H:i T'))->toBe('15:00 MSK')
        ->and(app(Timezones::class)->for(null))->toBe('UTC');
});

test('the profile page offers zones grouped by region', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->has('timezones.Europe')->where('siteTimezone', 'UTC'));
});
