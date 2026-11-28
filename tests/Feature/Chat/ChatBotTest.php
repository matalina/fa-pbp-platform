<?php

use App\Chat\ChatBot;
use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\ChatBotLine;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\Forum;
use App\Models\Group;
use App\Models\User;
use App\Support\SiteSettings;

beforeEach(function () {
    ChatBotLine::query()->delete();
    ChatBotLine::create(['kind' => 'saying', 'text' => 'Hello, {name}.']);
    ChatBotLine::create(['kind' => 'welcome', 'text' => 'Welcome in, {name}.']);
});

function botMessages(string $slug = 'ooc'): array
{
    return ChatMessage::query()->whereNull('user_id')
        ->where('channel_id', ChatChannel::query()->where('slug', $slug)->value('id'))
        ->orderBy('id')->pluck('message')->all();
}

test('FAbot answers when someone says its name, with a saying', function () {
    $member = User::factory()->create(['name' => 'Wren']);

    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'evening fabot!', 'as' => 'account'])->assertCreated();
    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'FAbotanist is not its name', 'as' => 'account'])->assertCreated();

    expect(botMessages())->toBe(['Hello, Wren.']);
    $this->actingAs($member)->getJson('/chat/ooc/messages?after=0')
        ->assertJsonPath('messages.1.who.kind', 'bot')
        ->assertJsonPath('messages.1.who.name', 'FAbot');
});

test('staff rename FAbot; it answers to its new name only', function () {
    $staff = User::factory()->staff()->create();
    $this->actingAs($staff)->put('/staff/chat/bot', ['name' => 'Kettle', 'announce' => true])->assertRedirect('/staff/chat/bot');

    expect(app(ChatBot::class)->name())->toBe('Kettle');

    $member = User::factory()->create(['name' => 'Wren']);
    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'FAbot?', 'as' => 'account']);
    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Kettle, are you there?', 'as' => 'account']);

    expect(botMessages())->toBe(['Hello, Wren.']);
});

test('staff add, change and remove FAbot\'s sayings and welcomes; members can\'t', function () {
    $staff = User::factory()->staff()->create();
    $this->actingAs(User::factory()->create())->post('/staff/chat/bot/lines', ['kind' => 'saying', 'text' => 'Nope'])->assertForbidden();

    $this->actingAs($staff)->post('/staff/chat/bot/lines', ['kind' => 'saying', 'text' => 'The Wheel turns.'])->assertRedirect();
    $line = ChatBotLine::query()->where('text', 'The Wheel turns.')->firstOrFail();
    $this->actingAs($staff)->put("/staff/chat/bot/lines/{$line->id}", ['kind' => 'welcome', 'text' => 'Come in.'])->assertRedirect();
    expect($line->refresh()->kind)->toBe('welcome');
    $this->actingAs($staff)->delete("/staff/chat/bot/lines/{$line->id}")->assertRedirect();
    expect(ChatBotLine::query()->find($line->id))->toBeNull();
});

test('FAbot stays quiet in channels where staff turned it off', function () {
    ChatChannel::query()->where('slug', 'ooc')->update(['bot_enabled' => false]);
    $member = User::factory()->create();

    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'FAbot?', 'as' => 'account']);
    $this->actingAs($member)->postJson('/chat/ooc/presence', ['as' => 'account', 'arrived' => true]);

    expect(botMessages())->toBe([]);
});

test('FAbot welcomes people who join, saved in history, once every few hours, never hidden members', function () {
    $member = User::factory()->create(['name' => 'Wren']);
    $character = Character::factory()->create(['user_id' => $member->id, 'first_name' => 'Nox', 'last_name' => 'Durante']);

    $this->actingAs($member)->postJson('/chat/ic/presence', ['as' => "c{$character->id}", 'arrived' => true])->assertOk();
    expect(botMessages('ic'))->toBe(['Welcome in, Nox Durante.']);

    // Leaving and coming back soon after: no second welcome.
    $this->actingAs($member)->postJson('/chat/ic/leave')->assertOk();
    $this->actingAs($member)->postJson('/chat/ic/presence', ['as' => "c{$character->id}", 'arrived' => true]);
    expect(botMessages('ic'))->toHaveCount(1);

    $hidden = User::factory()->create(['hide_online' => true]);
    $this->actingAs($hidden)->postJson('/chat/ooc/presence', ['as' => 'account', 'arrived' => true]);
    expect(botMessages('ooc'))->toBe([]);
});

test('FAbot announces new threads and replies in the default channel, with title, who and link', function () {
    $forum = Forum::factory()->create(['name' => 'Red Square']);
    $author = User::factory()->create(['name' => 'Poster']);
    $character = Character::factory()->create(['user_id' => $author->id, 'first_name' => 'Laszlo', 'last_name' => 'Kadar']);

    $thread = app(PostWriter::class)->startThread($author, $forum, 'The Last King', 'Secret words', $character);
    app(PostWriter::class)->reply($author, $thread, 'More secret words', null);

    $announcements = ChatMessage::query()->where('kind', ChatMessage::ANNOUNCE)->orderBy('id')->get();
    expect($announcements)->toHaveCount(2)
        ->and($announcements[0]->channel_id)->toBe(ChatChannel::query()->where('is_default', true)->value('id'))
        ->and($announcements[0]->data)->toMatchArray(['starts' => true, 'forum' => 'Red Square', 'title' => 'The Last King', 'who' => 'Laszlo Kadar'])
        ->and($announcements[1]->data['who'])->toBe('Poster')
        ->and($announcements[0]->message)->not->toContain('Secret');

    $this->actingAs($author)->getJson('/chat/ooc/messages?after=0')
        ->assertJsonPath('messages.0.html', fn (string $html) => str_contains($html, 'New thread in <strong>Red Square</strong>')
            && str_contains($html, 'href="'.$thread->url().'"'));
});

test('members-only forums are announced to a members\' channel; group forums, NSFW and switched-off are not', function () {
    $author = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $writer = app(PostWriter::class);
    $members = Forum::factory()->membersOnly()->create();
    $group = Group::factory()->create();
    $private = Forum::factory()->privateTo($group)->create();
    $author->groups()->attach($group->id);

    $writer->startThread($author, $members, 'Members thread', 'x', null);
    $writer->startThread($author, $private, 'Private thread', 'x', null);
    $writer->startThread($author, Forum::factory()->create(), 'Spicy', 'x', null, ['nsfw' => true]);

    app(SiteSettings::class)->set('chat_announce_posts', false);
    $writer->startThread($author, Forum::factory()->create(), 'While off', 'x', null);

    expect(ChatMessage::query()->where('kind', ChatMessage::ANNOUNCE)->get()->pluck('data.title')->all())->toBe(['Members thread']);
});

test('a group forum is announced when the default channel is only for that group', function () {
    $group = Group::factory()->create();
    $room = ChatChannel::factory()->privateTo($group)->create(['is_default' => true]);
    ChatChannel::query()->where('slug', 'ooc')->update(['is_default' => false]);
    $private = Forum::factory()->privateTo($group)->create();
    $author = User::factory()->create();
    $author->groups()->attach($group->id);

    app(PostWriter::class)->startThread($author, $private, 'Plot planning', 'x', null);

    expect(ChatMessage::query()->where('kind', ChatMessage::ANNOUNCE)->value('channel_id'))->toBe($room->id);
});
