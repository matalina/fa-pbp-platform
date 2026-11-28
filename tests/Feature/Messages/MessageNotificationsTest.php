<?php

use App\Broadcasting\ConversationChannel;
use App\Enums\NotificationKind;
use App\Events\InboxChanged;
use App\Events\MessagePosted;
use App\Messages\ConversationWriter;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\Event;

function pmWriter(): ConversationWriter
{
    return app(ConversationWriter::class);
}

function pmBell(User $user): array
{
    return test()->actingAs($user)->getJson('/notifications/recent')->json('items');
}

test('a new conversation notifies the other participants, not the sender', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    pmWriter()->start($alice, collect([$bob, $cara]), 'Heist', 'Hello');

    expect(UserNotification::where('kind', NotificationKind::Message)->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$bob->id, $cara->id])->sort()->values()->all());

    $items = pmBell($bob);
    expect($items[0]['text'])->toBe("{$alice->name} sent you a message: Heist");
});

test('replies share one notification per conversation until it is read', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = pmWriter()->start($alice, collect([$bob]), 'Heist', 'One');
    pmWriter()->reply($alice, $conversation, 'Two');
    pmWriter()->reply($alice, $conversation, 'Three');

    $notification = UserNotification::where('user_id', $bob->id)->sole();
    expect($notification->count)->toBe(3)
        ->and(pmBell($bob)[0]['text'])->toBe('3 new messages in Heist');

    // Reading the conversation clears it.
    $this->actingAs($bob)->get($conversation->url())->assertOk();
    expect($notification->fresh()->read_at)->not->toBeNull();

    pmWriter()->reply($alice, $conversation, 'Four');
    expect(UserNotification::where('user_id', $bob->id)->whereNull('read_at')->count())->toBe(1);
});

test('muted conversations send no notifications; leaving removes them', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    $conversation = pmWriter()->start($alice, collect([$bob, $cara]), 'Heist', 'One');

    pmWriter()->setMuted($bob, $conversation, true);
    pmWriter()->leave($cara, $conversation);
    expect(UserNotification::whereIn('user_id', [$bob->id, $cara->id])->count())->toBe(0);

    pmWriter()->reply($alice, $conversation, 'Anyone?');
    expect(UserNotification::whereIn('user_id', [$bob->id, $cara->id])->count())->toBe(0);
});

test('a notification for a conversation you left or muted disappears from the bell', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = pmWriter()->start($alice, collect([$bob]), 'Heist', 'One');
    expect(pmBell($bob))->toHaveCount(1);

    ConversationParticipant::where('user_id', $bob->id)->update(['left_at' => now()]);
    expect(pmBell($bob))->toHaveCount(0);
});

test('@mentions in a message only reach the participants', function () {
    [$alice, $bob, $outsider] = User::factory()->count(3)->create();
    $character = Character::factory()->for($bob, 'owner')->create();
    $outsiders = Character::factory()->for($outsider, 'owner')->create();

    pmWriter()->start($alice, collect([$bob]), 'Heist', "Ask @\"{$character->name}\"#c{$character->id} and @\"{$outsiders->name}\"#c{$outsiders->id}");

    expect(UserNotification::where('user_id', $outsider->id)->count())->toBe(0)
        ->and(UserNotification::where('user_id', $bob->id)->sole()->data['mention'])->toBeTrue()
        ->and(pmBell($bob)[0]['text'])->toBe("{$alice->name} mentioned you in Heist");
});

test('being added to a conversation is a notification', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    $conversation = pmWriter()->start($alice, collect([$bob]), 'Heist', 'One');
    pmWriter()->addParticipants($bob, $conversation, collect([$cara]));

    expect(pmBell($cara)[0]['text'])->toBe("{$bob->name} added you to Heist");
});

test('people who turned message notifications off get none, but the header count still moves', function () {
    Event::fake([InboxChanged::class]);
    [$alice, $bob] = User::factory()->count(2)->create();
    $bob->forceFill(['notifications_off' => [NotificationKind::Message->value]])->save();

    pmWriter()->start($alice, collect([$bob]), 'Heist', 'One');

    expect(UserNotification::where('user_id', $bob->id)->count())->toBe(0);
    Event::assertDispatched(InboxChanged::class, fn (InboxChanged $e) => $e->userId === $bob->id && $e->unread === 1);
});

test('replies are announced live on the conversation channel, without their text', function () {
    Event::fake([MessagePosted::class]);
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = pmWriter()->start($alice, collect([$bob]), 'Heist', 'One');
    $reply = pmWriter()->reply($bob, $conversation, 'Secret plans');

    Event::assertDispatched(MessagePosted::class, function (MessagePosted $e) use ($conversation, $reply, $bob) {
        return $e->conversationId === $conversation->id
            && $e->broadcastWith() === ['messageId' => $reply->id, 'by' => $bob->name]
            && $e->broadcastOn()->name === "private-messages.conversation.{$conversation->id}";
    });
});

test('only current participants can listen to a conversation live', function () {
    [$alice, $bob, $stranger, $staff] = [User::factory()->create(), User::factory()->create(), User::factory()->create(), User::factory()->staff()->create()];
    $conversation = pmWriter()->start($alice, collect([$bob]), 'Heist', 'One');
    $channel = app(ConversationChannel::class);

    expect($channel->join($alice, $conversation->id))->toBeTrue()
        ->and($channel->join($bob, $conversation->id))->toBeTrue()
        ->and($channel->join($stranger, $conversation->id))->toBeFalse()
        // Staff included: private messages stay private.
        ->and($channel->join($staff, $conversation->id))->toBeFalse()
        ->and($channel->join($alice, 999999))->toBeFalse();

    pmWriter()->leave($bob, $conversation);
    expect($channel->join($bob->fresh(), $conversation->id))->toBeFalse();
});

test('editing a message to mention a participant tells only them, once', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    $conversation = pmWriter()->start($alice, collect([$bob, $cara]), 'Heist', 'One');
    $this->actingAs($bob)->get($conversation->url());
    $this->actingAs($cara)->get($conversation->url());
    $message = $conversation->messages()->first();

    pmWriter()->edit($alice, $message, "One, @\"{$bob->name}\"#a{$bob->id}");
    pmWriter()->edit($alice, $message->fresh(), "One, @\"{$bob->name}\"#a{$bob->id}!");

    expect(UserNotification::where('user_id', $bob->id)->whereNull('read_at')->count())->toBe(1)
        ->and(UserNotification::where('user_id', $cara->id)->whereNull('read_at')->count())->toBe(0);
    expect(Conversation::count())->toBe(1);
});
