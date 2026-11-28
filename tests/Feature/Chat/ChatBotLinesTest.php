<?php

use App\Models\ChatBotLine;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\User;

test('FAbot starts with the old IRC bot\'s welcomes and sayings, repeats kept', function () {
    $welcomes = ChatBotLine::query()->where('kind', 'welcome')->orderBy('id')->pluck('text')->all();
    $sayings = ChatBotLine::query()->where('kind', 'saying')->orderBy('id')->pluck('text')->all();

    expect($welcomes)->toHaveCount(18)
        ->and($welcomes[0])->toBe('{name}, welcome back!')
        ->and($welcomes[17])->toBe('Oh. Not you again.')
        ->and(array_count_values($welcomes)['Oh, no! Not {name} again.'])->toBe(3)
        ->and($sayings)->toHaveCount(12)
        ->and($sayings[0])->toBe('Huzzah!')
        ->and($sayings)->toContain("I don't suffer from insanity. I enjoy every minute of it.")
        ->and(ChatBotLine::query()->where('text', 'like', '%lattice%')->exists())->toBeFalse();
});

test('staff can add a line that is already on the list, to make it come up more often', function () {
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->post('/staff/chat/bot/lines', ['kind' => 'saying', 'text' => 'Huzzah!'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(ChatBotLine::query()->where('kind', 'saying')->where('text', 'Huzzah!')->count())->toBe(2);
});

test('FAbot says "How are you?" to hi, hey or hello, as whole words', function (string $said, bool $greeting) {
    $member = User::factory()->create(['name' => 'Wren']);

    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => $said, 'as' => 'account'])->assertCreated();

    $reply = ChatMessage::query()->whereNull('user_id')
        ->where('channel_id', ChatChannel::query()->where('slug', 'ooc')->value('id'))
        ->latest('id')->value('message');

    expect($reply === 'How are you, Wren?')->toBe($greeting)
        ->and($reply)->not->toBeNull();
})->with([
    ['Hi FAbot!', true],
    ['hey, fabot', true],
    ['FAbot, HELLO there', true],
    ['this is for FAbot', false],
    ['FAbot, they said so', false],
    ['FAbot: shiny', false],
]);
