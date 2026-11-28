<?php

use App\Broadcasting\ThreadChannel;
use App\Broadcasting\UserChannel;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Thread;
use App\Models\User;

test('members only hear their own notifications', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $channel = new UserChannel;

    expect($channel->join($user, $user->id))->toBeTrue()
        ->and($channel->join($user, $other->id))->toBeFalse();
});

test('a deleted member hears nothing', function () {
    $user = User::factory()->create(['deleted_member_at' => now()]);

    expect((new UserChannel)->join($user, $user->id))->toBeFalse();
});

test('a public thread can be followed live by any member', function () {
    $thread = Thread::factory()->create(['forum_id' => Forum::factory()->create()->id]);

    expect(app(ThreadChannel::class)->join(User::factory()->create(), $thread->id))->toBeTrue();
});

test('a private forum\'s threads are only for its groups', function () {
    $group = Group::factory()->create();
    $forum = Forum::factory()->privateTo($group)->create();
    $thread = Thread::factory()->create(['forum_id' => $forum->id]);
    $member = User::factory()->create();
    $insider = User::factory()->create();
    $insider->groups()->attach($group->id);

    expect(app(ThreadChannel::class)->join($member, $thread->id))->toBeFalse()
        ->and(app(ThreadChannel::class)->join($insider, $thread->id))->toBeTrue();
});

test('NSFW threads are not for under-18s or members without a birthdate', function () {
    $thread = Thread::factory()->create(['forum_id' => Forum::factory()->create()->id, 'is_nsfw' => true]);
    $minor = User::factory()->create(['birthdate' => now()->subYears(15)]);
    $unknown = User::factory()->create();
    $adult = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $channel = app(ThreadChannel::class);

    expect($channel->join($minor, $thread->id))->toBeFalse()
        ->and($channel->join($unknown, $thread->id))->toBeFalse()
        ->and($channel->join($adult, $thread->id))->toBeTrue();
});

test('hidden threads are for moderators only', function () {
    $thread = Thread::factory()->create(['forum_id' => Forum::factory()->create()->id, 'visible' => Thread::HIDDEN]);

    expect(app(ThreadChannel::class)->join(User::factory()->create(), $thread->id))->toBeFalse()
        ->and(app(ThreadChannel::class)->join(User::factory()->staff()->create(), $thread->id))->toBeTrue();
});
