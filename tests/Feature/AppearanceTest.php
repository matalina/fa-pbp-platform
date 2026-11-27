<?php

use App\Models\User;
use App\Support\SiteSettings;
use Inertia\Testing\AssertableInertia as Assert;

test('the site starts in dark mode by default', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<html lang="en" class="dark">', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('appearance.mode', 'dark')
            ->where('appearance.preference', null)
            ->where('appearance.siteDefault', 'dark'));
});

test('staff can change the site-wide default mode', function () {
    app(SiteSettings::class)->set('appearance', 'light');

    $this->get('/')
        ->assertDontSee('class="dark"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('appearance.mode', 'light')
            ->where('appearance.siteDefault', 'light'));
});

test('an invalid site default falls back to dark', function () {
    app(SiteSettings::class)->set('appearance', 'purple');

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('appearance.siteDefault', 'dark'));
});

test('visitors can pick a mode, kept in a cookie', function () {
    $this->from('/')->put('/appearance', ['appearance' => 'light'])
        ->assertRedirect('/')
        ->assertCookie('appearance', 'light', false);

    $this->withUnencryptedCookie('appearance', 'light')
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('appearance.mode', 'light')
            ->where('appearance.preference', 'light'));
});

test('a signed-in member\'s choice is saved on their account and overrides the default', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->from('/')->put('/appearance', ['appearance' => 'light'])->assertRedirect('/');

    expect($user->fresh()->appearance)->toBe('light');

    $this->actingAs($user)->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('appearance.mode', 'light'));
});

test('a member\'s choice wins over a visitor cookie', function () {
    $user = User::factory()->create(['appearance' => 'dark']);

    $this->actingAs($user)
        ->withUnencryptedCookie('appearance', 'light')
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('appearance.mode', 'dark'));
});

test('choosing the site default clears a member\'s choice', function () {
    $user = User::factory()->create(['appearance' => 'light']);

    $this->actingAs($user)->put('/appearance', ['appearance' => 'default']);

    expect($user->fresh()->appearance)->toBeNull();
});

test('following the device renders the media-query script', function () {
    $this->withUnencryptedCookie('appearance', 'system')
        ->get('/')
        ->assertSee("matchMedia('(prefers-color-scheme: dark)')", false);
});

test('only known modes are accepted', function () {
    $this->put('/appearance', ['appearance' => 'sepia'])->assertSessionHasErrors('appearance');
});

test('placeholder sections and the credits page render in the site frame', function (string $path) {
    $this->get($path)->assertOk();
})->with(['/forums', '/wiki', '/chat', '/characters', '/search', '/credits']);
