<?php

use App\Messages\ConversationWriter;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Draft;
use App\Models\PrivateMessage;
use App\Models\PrivateMessageRevision;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function conversations(): ConversationWriter
{
    return app(ConversationWriter::class);
}

function startConversation(User $from, array $to, string $text = 'Shall we plan the heist?'): Conversation
{
    return conversations()->start($from, collect($to), 'Heist planning', $text);
}

test('a member starts a conversation with several people, always as the account', function () {
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $cara = User::factory()->create();
    $character = Character::factory()->for($alice, 'owner')->create();
    Draft::create(['user_id' => $alice->id, 'key' => 'pm:0', 'message' => 'half-written']);

    $this->actingAs($alice)->post('/messages', [
        'to' => [$bob->id, $cara->id],
        'subject' => 'Heist planning',
        'message' => 'Shall we plan it?',
        'about' => $character->id,
    ])->assertRedirect();

    $conversation = Conversation::sole();
    $message = PrivateMessage::sole();

    expect($conversation->subject)->toBe('Heist planning')
        ->and($conversation->user_id)->toBe($alice->id)
        ->and($conversation->members()->pluck('users.id')->sort()->values()->all())->toBe(collect([$alice->id, $bob->id, $cara->id])->sort()->values()->all())
        ->and($message->user_id)->toBe($alice->id)
        // re: [character] links the profile; it is never sent as the character.
        ->and($message->about_character_id)->toBe($character->id)
        ->and($conversation->messages_count)->toBe(1)
        ->and(Draft::count())->toBe(0);
});

test('only participants can open a conversation; everyone else gets a 404', function () {
    [$alice, $bob, $stranger] = User::factory()->count(3)->create();
    $conversation = startConversation($alice, [$bob]);
    $this->get($conversation->url())->assertRedirect('/login');

    $this->actingAs($bob)->get($conversation->url())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('messages/Conversation')
            ->where('conversation.subject', 'Heist planning')
            ->has('messages', 1)
            ->has('people', 2));

    $this->actingAs($stranger)->get($conversation->url())->assertNotFound();
    $this->actingAs($stranger)->get(PrivateMessage::sole()->url())->assertNotFound();
});

test('replies thread in order and track each participant’s reading', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = startConversation($alice, [$bob]);

    $this->actingAs($bob)->post("/messages/{$conversation->id}/reply", ['message' => 'Count me in.'])->assertRedirect();
    $this->travel(1)->minute();
    $this->actingAs($alice)->post("/messages/{$conversation->id}/reply", ['message' => 'Good.'])->assertRedirect();

    expect($conversation->fresh()->messages_count)->toBe(3)
        ->and(PrivateMessage::orderBy('id')->pluck('user_id')->all())->toBe([$alice->id, $bob->id, $alice->id]);

    // Bob read up to his own reply; Alice's newer one is his first unread.
    $last = PrivateMessage::latest('id')->first();
    $this->actingAs($bob)->get("/messages/{$conversation->id}/unread")->assertRedirect($conversation->url()."#m{$last->id}");

    $this->actingAs($bob)->get($conversation->url())->assertOk();
    expect($conversation->participant($bob)->read_at->equalTo($last->created_at))->toBeTrue();
});

test('nobody can reply in a conversation they are not in', function () {
    [$alice, $bob, $stranger] = User::factory()->count(3)->create();
    $conversation = startConversation($alice, [$bob]);

    $this->actingAs($stranger)->post("/messages/{$conversation->id}/reply", ['message' => 'Hi'])->assertNotFound();
    expect(PrivateMessage::count())->toBe(1);
});

test('recipients must be approved, current accounts', function () {
    $alice = User::factory()->create();
    $pending = User::factory()->pending()->create();

    $this->actingAs($alice)->post('/messages', [
        'to' => [$pending->id], 'subject' => 'Hi', 'message' => 'Hello',
    ])->assertSessionHasErrors('to');

    $this->actingAs($alice)->post('/messages', [
        'to' => [$alice->id], 'subject' => 'Hi', 'message' => 'Hello',
    ])->assertSessionHasErrors('to');

    expect(Conversation::count())->toBe(0);
});

test('any participant can add people, who then see the whole conversation', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    $conversation = startConversation($alice, [$bob]);

    $this->actingAs($cara)->get($conversation->url())->assertNotFound();

    $this->actingAs($bob)->post("/messages/{$conversation->id}/people", ['users' => [$cara->id]])->assertRedirect();

    $this->actingAs($cara)->get($conversation->url())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('messages', 2)
            ->where('messages.1.kind', 'added')
            ->where('messages.1.text', "{$bob->name} added {$cara->name}."));
});

test('leaving takes the conversation away without affecting the others', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    $conversation = startConversation($alice, [$bob, $cara]);

    $this->actingAs($cara)->post("/messages/{$conversation->id}/leave")->assertRedirect('/messages');

    $this->actingAs($cara)->get($conversation->url())->assertNotFound();
    $this->actingAs($alice)->get($conversation->url())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('people', 2)->where('messages.1.text', "{$cara->name} left the conversation."));

    // Someone can add them back.
    $this->actingAs($alice)->post("/messages/{$conversation->id}/people", ['users' => [$cara->id]])->assertRedirect();
    $this->actingAs($cara)->get($conversation->url())->assertOk();
});

test('members edit their own messages, keeping earlier versions for participants only', function () {
    [$alice, $bob, $stranger] = User::factory()->count(3)->create();
    $conversation = startConversation($alice, [$bob], 'First version');
    $message = PrivateMessage::sole();

    $this->actingAs($bob)->patch("/messages/m/{$message->id}", ['message' => 'Hijacked'])->assertForbidden();

    $this->actingAs($alice)->patch("/messages/m/{$message->id}", ['message' => 'Second version', 'reason' => 'typo'])->assertRedirect();

    $message->refresh();
    expect($message->message)->toBe('Second version')
        ->and($message->edit_reason)->toBe('typo')
        ->and(PrivateMessageRevision::sole()->message)->toBe('First version');

    $this->actingAs($bob)->get("/messages/m/{$message->id}/history")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('messages/History')->has('revisions', 1));
    $this->actingAs($stranger)->get("/messages/m/{$message->id}/history")->assertNotFound();
});

test('a deleted member’s messages stay, shown as Deleted member', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = startConversation($alice, [$bob]);
    $alice->forceFill(['deleted_member_at' => now(), 'name' => 'Deleted member 1'])->save();

    $this->actingAs($bob)->get($conversation->url())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.author.name', 'Deleted member')
            ->where('messages.0.author.url', null));
});

test('mute and archive are each person’s own', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = startConversation($alice, [$bob]);

    $this->actingAs($bob)->put("/messages/{$conversation->id}/mute", ['muted' => true])->assertRedirect();
    $this->actingAs($bob)->put("/messages/{$conversation->id}/archive", ['archived' => true])->assertRedirect();

    $bobs = ConversationParticipant::where('user_id', $bob->id)->sole();
    $alices = ConversationParticipant::where('user_id', $alice->id)->sole();

    expect($bobs->muted_at)->not->toBeNull()
        ->and($bobs->archived_at)->not->toBeNull()
        ->and($alices->muted_at)->toBeNull()
        ->and($alices->archived_at)->toBeNull();
});

test('the draft key patterns cover private messages', function () {
    $user = User::factory()->create();

    foreach (['pm:0', 'conversation:4', 'message:9'] as $key) {
        $this->actingAs($user)->putJson('/forums/drafts', ['key' => $key, 'message' => 'x'])->assertOk();
    }

    expect(Draft::count())->toBe(3);
});
