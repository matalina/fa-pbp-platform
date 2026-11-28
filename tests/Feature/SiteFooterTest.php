<?php

use Inertia\Testing\AssertableInertia as Assert;

test('every footer link leads somewhere: the site pages and contact staff', function (string $path) {
    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->component('site/Show')->has('page.description'));
})->with(['/rules', '/terms', '/privacy', '/credits']);

test('contact staff from the footer asks visitors to log in first', function () {
    $this->get('/contact-staff')->assertRedirect('/login');
});
