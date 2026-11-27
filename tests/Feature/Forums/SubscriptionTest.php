<?php

use App\Forums\PostWriter;
use App\Forums\Subscriptions;
use App\Models\Forum;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('posting does not subscribe anyone until they turn the setting on', function () {
    $user = User::factory()->create();
    $thread = app(PostWriter::class)->startThread($user, Forum::factory()->create(), 'x', 'x', null);

    expect(app(Subscriptions::class)->isSubscribed($user, $thread))->toBeFalse()
        ->and($user->fresh()->subscribe_on_post)->toBeFalse();
});

test('with the setting on, posting subscribes, but an unsubscribe sticks', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->put('/settings/forums', ['subscribe_on_post' => true])->assertRedirect();
    $user->refresh();

    $writer = app(PostWriter::class);
    $thread = $writer->startThread($user, Forum::factory()->create(), 'x', 'x', null);
    $subscriptions = app(Subscriptions::class);
    expect($subscriptions->isSubscribed($user, $thread))->toBeTrue();

    $this->actingAs($user)->put("/forums/t/{$thread->id}/subscription", ['subscribed' => false])->assertRedirect();
    $writer->reply($user, $thread, 'again', null);

    expect($subscriptions->isSubscribed($user, $thread))->toBeFalse()
        ->and(DB::table('thread_subscriptions')->count())->toBe(1);
});

test('the thread toggle subscribes without the setting', function () {
    $user = User::factory()->create();
    $thread = app(PostWriter::class)->startThread(User::factory()->create(), Forum::factory()->create(), 'x', 'x', null);

    $this->actingAs($user)->put("/forums/t/{$thread->id}/subscription", ['subscribed' => true])->assertRedirect();

    expect(app(Subscriptions::class)->isSubscribed($user, $thread))->toBeTrue();
    $this->actingAs($user)->get($thread->url())
        ->assertInertia(fn ($page) => $page->where('thread.subscribed', true));
});

test('the forum settings page shows the setting', function () {
    $this->actingAs(User::factory()->create())->get('/settings/forums')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/Forums')->where('subscribeOnPost', false));
});
