<?php

use Inertia\Testing\AssertableInertia as Assert;

test('the rules, terms, privacy and credits pages exist with titles and descriptions', function (string $path, string $title) {
    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('title', $title)
        ->has('description'));
})->with([
    ['/rules', 'Rules'],
    ['/terms', 'Terms of Service'],
    ['/privacy', 'Privacy'],
]);

test('the credits page exists', function () {
    $this->get('/credits')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Credits'));
});
