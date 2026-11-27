<?php

use App\Models\Group;
use App\Models\User;
use App\Support\SiteSettings;
use Inertia\Testing\AssertableInertia as Assert;

function adminWithTwoFactor(): User
{
    return User::factory()->admin()->withTwoFactor()->create();
}

test('the in-game year defaults to 2067 and is shared with every page', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.gameYear', 2067));
    $this->get('/credits')->assertInertia(fn (Assert $page) => $page->where('site.gameYear', 2067));
});

test('a changed year reaches every page', function () {
    app(SiteSettings::class)->set('game_year', 2068);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.gameYear', 2068));
});

test('an out-of-range stored year falls back to the default', function () {
    app(SiteSettings::class)->set('game_year', 99999);

    expect(app(SiteSettings::class)->gameYear())->toBe(2067);
});

test('admins can see and save site settings', function () {
    $admin = adminWithTwoFactor();

    $this->actingAs($admin)->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Settings')
            ->where('settings.game_year', 2067)
            ->where('settings.appearance', 'dark')
            ->where('settings.timezone', 'UTC'));

    $this->actingAs($admin)->put('/admin/settings', [
        'game_year' => 2068,
        'appearance' => 'light',
        'timezone' => 'Europe/Moscow',
    ])->assertRedirect('/admin/settings')->assertSessionHasNoErrors();

    $settings = app(SiteSettings::class);
    $settings->forget();

    expect($settings->gameYear())->toBe(2068)
        ->and($settings->defaultAppearance())->toBe('light')
        ->and($settings->defaultTimezone())->toBe('Europe/Moscow');

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('site.gameYear', 2068)
        ->where('appearance.siteDefault', 'light')
        ->where('timezone', 'Europe/Moscow'));
});

test('the year must be a whole number in a sensible range', function (mixed $year) {
    $this->actingAs(adminWithTwoFactor())->put('/admin/settings', [
        'game_year' => $year,
        'appearance' => 'dark',
        'timezone' => 'UTC',
    ])->assertSessionHasErrors('game_year');
})->with(['', 'soon', 1899, 3001, 2067.5]);

test('only admins can open site settings, not staff or members', function () {
    $this->get('/admin/settings')->assertRedirect('/login');

    $staff = User::factory()->withTwoFactor()->create();
    Group::staff()->members()->attach($staff);

    $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
    $this->actingAs(User::factory()->withTwoFactor()->create())->get('/admin/settings')->assertForbidden();
    $this->actingAs($staff)->put('/admin/settings', ['game_year' => 2070, 'appearance' => 'dark', 'timezone' => 'UTC'])->assertForbidden();
});

test('admins need two-factor login to change site settings', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/settings')
        ->assertRedirect(route('security.edit'));
});
