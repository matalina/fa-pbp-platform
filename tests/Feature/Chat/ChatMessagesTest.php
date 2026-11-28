<?php

use App\Enums\CharacterStatus;
use App\Enums\NotificationKind;
use App\Models\Character;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\Group;
use App\Models\Report;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;

function chatCharacter(User $owner, array $attributes = []): Character
{
    return Character::factory()->create(['user_id' => $owner->id, ...$attributes]);
}

test('members speak in OOC as their account or one of their approved characters', function () {
    $member = User::factory()->create(['name' => 'Wren']);
    $nox = chatCharacter($member, ['first_name' => 'Nox', 'last_name' => 'Durante', 'speech_color_dark' => '#7FC8F8']);

    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Evening all', 'as' => 'account'])
        ->assertCreated()
        ->assertJsonPath('message.who.name', 'Wren')
        ->assertJsonPath('message.who.kind', 'account');

    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => '[speech]"Snow again."[/speech]', 'as' => "c{$nox->id}"])
        ->assertCreated()
        ->assertJsonPath('message.who.name', 'Nox Durante')
        ->assertJsonPath('message.who.style', '--fa-cl:#7FC8F8;--fa-cd:#7FC8F8')
        ->assertJsonPath('message.who.owner', 'Wren');

    $speech = ChatMessage::query()->latest('id')->firstOrFail();
    expect($speech->character_id)->toBe($nox->id);

    $this->actingAs($member)->getJson('/chat/ooc/messages?after=0')
        ->assertOk()
        ->assertJsonCount(2, 'messages')
        ->assertJsonPath('messages.1.html', fn (string $html) => str_contains($html, 'fa-ct fa-speech') && str_contains($html, '--fa-cd:#7FC8F8'));
});

test('IC channels allow characters only', function () {
    $member = User::factory()->create();
    $character = chatCharacter($member);

    $this->actingAs($member)->postJson('/chat/ic/messages', ['message' => 'Hi', 'as' => 'account'])
        ->assertUnprocessable()->assertJsonValidationErrors(['as' => 'IC channels allow characters only.']);
    $this->actingAs($member)->postJson('/chat/ic/messages', ['message' => 'Hi', 'as' => "c{$character->id}"])->assertCreated();

    $this->actingAs($member)->get('/chat/ic')->assertInertia(fn ($page) => $page
        ->component('chat/Room')
        ->has('speakAs', 1)
        ->where('speakAs.0.value', "c{$character->id}"));
});

test('shared NPCs like Legione Sumus, other people\'s characters and unapproved ones are never on offer', function () {
    $member = User::factory()->create();
    $legione = Character::factory()->shared()->create(['first_name' => 'Legione', 'last_name' => 'Sumus']);
    $draft = chatCharacter($member, ['status' => CharacterStatus::Draft]);
    $someoneElse = chatCharacter(User::factory()->create());

    foreach ([$legione, $draft, $someoneElse] as $character) {
        $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Hi', 'as' => "c{$character->id}"])
            ->assertUnprocessable()->assertJsonValidationErrors('as');
    }

    $this->actingAs($member)->get('/chat/ooc')->assertInertia(fn ($page) => $page->has('speakAs', 1)->where('speakAs.0.value', 'account'));
    expect(ChatMessage::query()->count())->toBe(0);
});

test('/me makes an emote', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => '/me shakes the snow off', 'as' => 'account'])
        ->assertCreated()->assertJsonPath('message.kind', 'emote');

    expect(ChatMessage::query()->firstOrFail()->message)->toBe('shakes the snow off');
});

test('chat keeps to short-message formatting: no images, videos or block layout', function () {
    $member = User::factory()->create();

    $response = $this->actingAs($member)->postJson('/chat/ooc/messages', [
        'message' => "[b]bold[/b] *it* [img]https://example.com/a.png[/img] ![x](https://example.com/b.png) [spoiler]hush[/spoiler]\n# Heading",
        'as' => 'account',
    ])->assertCreated();

    $html = $response->json('message.html');
    expect($html)->toContain('<b>bold</b>')->toContain('<em>it</em>')->toContain('fa-spoiler')
        ->not->toContain('<img')->not->toContain('<h1');
});

test('mentions notify only people who can read the channel', function () {
    $group = Group::factory()->create();
    $room = ChatChannel::factory()->privateTo($group)->create();
    $speaker = User::factory()->create();
    $speaker->groups()->attach($group->id);
    $inside = User::factory()->create(['name' => 'Insider']);
    $inside->groups()->attach($group->id);
    $outside = User::factory()->create(['name' => 'Outsider']);

    $this->actingAs($speaker)->postJson("{$room->url()}/messages", [
        'message' => "@\"Insider\"#a{$inside->id} and @\"Outsider\"#a{$outside->id}",
        'as' => 'account',
    ])->assertCreated();

    expect(UserNotification::query()->where('kind', NotificationKind::Chat)->pluck('user_id')->all())->toBe([$inside->id]);

    $this->actingAs($inside)->get('/notifications')->assertOk()
        ->assertInertia(fn ($page) => $page->where('items.0.text', "{$speaker->name} mentioned you in {$room->name} chat"));
});

test('writers edit their own messages, marked edited, with the earlier text kept for moderators', function () {
    $member = User::factory()->create();
    $other = User::factory()->create();
    $mod = User::factory()->staff()->create();

    $id = $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Teh snow', 'as' => 'account'])->json('message.id');

    $this->actingAs($other)->putJson("/chat/m/{$id}", ['message' => 'Hijacked'])->assertForbidden();
    $this->actingAs($member)->putJson("/chat/m/{$id}", ['message' => 'The snow'])
        ->assertOk()->assertJsonPath('message.edited', true);

    $this->actingAs($member)->getJson("/chat/m/{$id}/history")->assertForbidden();
    $this->actingAs($mod)->getJson("/chat/m/{$id}/history")->assertOk()->assertJsonPath('versions.0.text', 'Teh snow');
});

test('moderators hide messages (still shown to them, marked) and delete them for good', function () {
    $member = User::factory()->create();
    $reader = User::factory()->create();
    $mod = User::factory()->staff()->create();
    $id = $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Rude', 'as' => 'account'])->json('message.id');

    $this->actingAs($member)->postJson("/chat/m/{$id}/hide")->assertForbidden();
    $this->actingAs($mod)->postJson("/chat/m/{$id}/hide", ['reason' => 'Rude'])->assertOk()->assertJsonPath('message.hidden', true);

    $this->actingAs($reader)->getJson('/chat/ooc/messages?after=0')->assertJsonCount(0, 'messages');
    $this->actingAs($reader)->getJson("/chat/m/{$id}")->assertJsonPath('message', null);
    $this->actingAs($mod)->getJson('/chat/ooc/messages?after=0')->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.hidden', true);

    $this->actingAs($mod)->deleteJson("/chat/m/{$id}", ['reason' => 'Gone'])->assertOk();
    expect(ChatMessage::query()->find($id))->toBeNull()
        ->and(DB::table('moderation_log')->orderBy('id')->pluck('action')->all())->toBe(['chat.hide', 'chat.delete']);
});

test('members report a message to the channel\'s moderators, who handle it from the reports queue', function () {
    $member = User::factory()->create();
    $reporter = User::factory()->create();
    $mod = User::factory()->staff()->create();
    $id = $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Not nice', 'as' => 'account'])->json('message.id');

    $this->actingAs($member)->postJson("/chat/m/{$id}/report", ['reason' => 'Me'])->assertUnprocessable();
    $this->actingAs($reporter)->postJson("/chat/m/{$id}/report", ['reason' => 'Unkind'])->assertOk();

    $report = Report::query()->firstOrFail();
    expect($report->kind)->toBe('chat')
        ->and(UserNotification::query()->where('kind', NotificationKind::Report)->pluck('user_id')->all())->toContain($mod->id)
        ->and(UserNotification::query()->where('kind', NotificationKind::Report)->pluck('user_id')->all())->not->toContain($member->id);

    $this->actingAs($mod)->get('/moderation/reports')->assertOk()
        ->assertInertia(fn ($page) => $page->where('reports.0.chat.channel', 'OOC')->where('reports.0.chat.excerpt', 'Not nice'));

    $this->actingAs($mod)->post("/moderation/reports/{$report->id}/handle", ['note' => 'Spoke to them'])->assertRedirect();
    expect($report->refresh()->status)->toBe(Report::HANDLED);
});

test('unread counts show in the channel list and clear when read', function () {
    $member = User::factory()->create();
    $reader = User::factory()->create();
    $character = chatCharacter($member);
    $this->actingAs($reader)->get('/chat/ooc')->assertOk();

    $this->actingAs($member)->postJson('/chat/ic/messages', ['message' => 'One', 'as' => "c{$character->id}"]);
    $this->actingAs($member)->postJson('/chat/ic/messages', ['message' => 'Two', 'as' => "c{$character->id}"]);

    $ic = ChatChannel::query()->where('slug', 'ic')->value('id');
    $this->actingAs($reader)->getJson('/chat/unread')->assertJsonPath("unread.{$ic}", 2);
    $this->actingAs($reader)->get('/chat/ic')->assertOk();
    $this->actingAs($reader)->getJson('/chat/unread')->assertJsonPath("unread.{$ic}", 0);
});
