<?php

use App\Messages\ConversationWriter;
use App\Messages\Inbox;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function inboxConversation(User $from, User $to, string $subject = 'Plans'): Conversation
{
    return app(ConversationWriter::class)->start($from, collect([$to]), $subject, 'Hello');
}

test('the inbox lists your conversations, newest first, with unread ones marked', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    inboxConversation($alice, $bob, 'Older');
    $this->travel(1)->minute();
    inboxConversation($cara, $bob, 'Newer');
    inboxConversation($alice, $cara, 'Not Bob’s');

    $this->actingAs($bob)->get('/messages')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('messages/Inbox')
            ->has('conversations', 2)
            ->where('conversations.0.subject', 'Newer')
            ->where('conversations.0.unread', true)
            ->where('conversations.0.with', [$cara->name])
            ->where('unread', 2));
});

test('the header counts conversations with unread messages, leaving out muted ones', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $one = inboxConversation($alice, $bob);
    inboxConversation($alice, $bob);
    $inbox = app(Inbox::class);

    expect($inbox->unreadCount($bob))->toBe(2)
        // Your own message never counts as unread.
        ->and($inbox->unreadCount($alice))->toBe(0);

    app(ConversationWriter::class)->setMuted($bob, $one, true);
    expect($inbox->unreadCount($bob))->toBe(1);

    $this->actingAs($bob)->get('/messages')
        ->assertInertia(fn (Assert $page) => $page->where('messages.unread', 1));
});

test('reading a conversation clears its unread mark', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = inboxConversation($alice, $bob);

    $this->actingAs($bob)->get($conversation->url())->assertOk();

    expect(app(Inbox::class)->unreadCount($bob))->toBe(0);
});

test('an archived conversation comes back to the inbox when a new message arrives', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = inboxConversation($alice, $bob);
    $writer = app(ConversationWriter::class);
    $writer->setArchived($bob, $conversation, true);

    $this->actingAs($bob)->get('/messages')->assertInertia(fn (Assert $page) => $page->has('conversations', 0));
    $this->actingAs($bob)->get('/messages?folder=archived')->assertInertia(fn (Assert $page) => $page->has('conversations', 1));

    $this->travel(1)->minute();
    $writer->reply($alice, $conversation, 'Still there?');

    $this->actingAs($bob)->get('/messages')->assertInertia(fn (Assert $page) => $page->has('conversations', 1));
    $this->actingAs($bob)->get('/messages?folder=archived')->assertInertia(fn (Assert $page) => $page->has('conversations', 0));
});

test('people looking for someone to message find accounts and the players of characters', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create(['name' => 'Bobrov']);
    Character::factory()->for($bob, 'owner')->create(['first_name' => 'Zinaida', 'last_name' => 'Petrova']);
    User::factory()->pending()->create(['name' => 'Bobby Pending']);

    $this->actingAs($alice)->getJson('/messages/recipients?q=bob')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id', $bob->id);

    $this->actingAs($alice)->getJson('/messages/recipients?q=zinaida')
        ->assertOk()
        ->assertJsonPath('0.id', $bob->id)
        ->assertJsonPath('0.detail', 'Plays Zinaida Petrova');
});
