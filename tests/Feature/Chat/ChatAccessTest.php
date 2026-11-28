<?php

use App\Broadcasting\ChatChannelBroadcast;
use App\Chat\ChatAccess;
use App\Enums\Permission;
use App\Models\Character;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\ChatRestriction;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('chat starts with an IC and an OOC channel, OOC the default', function () {
    $access = app(ChatAccess::class);

    expect(ChatChannel::query()->pluck('slug')->sort()->values()->all())->toBe(['ic', 'ooc'])
        ->and($access->defaultChannel()?->slug)->toBe('ooc')
        ->and($access->findBySlug('ic')?->is_ic)->toBeTrue();
});

test('visitors are sent to sign in, and /chat puts members in the default channel', function () {
    $this->get('/chat')->assertRedirect('/login');
    $this->get('/chat/ooc')->assertRedirect('/login');

    $this->actingAs(User::factory()->create())->get('/chat')->assertRedirect('/chat/ooc');
});

test('members read members\' channels; a group channel is for its groups and staff', function () {
    $group = Group::factory()->create();
    $room = ChatChannel::factory()->privateTo($group)->create(['name' => 'Scene room']);
    $member = User::factory()->create();
    $insider = User::factory()->create();
    $insider->groups()->attach($group->id);
    $staff = User::factory()->staff()->create();

    $this->actingAs($member)->get('/chat/ooc')->assertOk();
    $this->actingAs($member)->get($room->url())->assertNotFound();
    $this->actingAs($insider)->get($room->url())->assertOk();
    $this->actingAs($staff)->get($room->url())->assertOk();

    $channel = app(ChatChannelBroadcast::class);
    expect($channel->join($member, $room->id))->toBeFalse()
        ->and($channel->join($insider, $room->id))->toBeTrue()
        ->and($channel->join($member, ChatChannel::query()->where('slug', 'ooc')->value('id')))->toBeTrue();
});

test('accounts waiting for approval speak as themselves in the main OOC channel only', function () {
    $pending = User::factory()->pending()->create(['name' => 'Newcomer']);
    $room = ChatChannel::factory()->create(['name' => 'Lounge two']);

    $this->actingAs($pending)->get('/chat/ooc')->assertOk()
        ->assertInertia(fn ($page) => $page->where('cannotPost', null)->has('speakAs', 1)->where('speakAs.0.value', 'account'));
    $this->actingAs($pending)->postJson('/chat/ooc/messages', ['message' => 'Hello, everyone', 'as' => 'account'])
        ->assertCreated()->assertJsonPath('message.who.name', 'Newcomer');

    // They edit their own message like anyone.
    $id = ChatMessage::query()->latest('id')->value('id');
    $this->actingAs($pending)->putJson("/chat/m/{$id}", ['message' => 'Hello, all'])->assertOk();

    // Everywhere else they only read.
    $this->actingAs($pending)->get('/chat/ic')->assertOk()
        ->assertInertia(fn ($page) => $page->where('cannotPost', 'Until staff approve your account, you can chat in OOC.')->has('speakAs', 0));
    $this->actingAs($pending)->postJson('/chat/ic/messages', ['message' => 'Hi', 'as' => 'account'])->assertForbidden();
    $this->actingAs($pending)->postJson("{$room->url()}/messages", ['message' => 'Hi', 'as' => 'account'])->assertForbidden();
});

test('waiting accounts never speak as a character, even one they own', function () {
    $pending = User::factory()->pending()->create();
    $character = Character::factory()->create(['user_id' => $pending->id]);

    $this->actingAs($pending)->postJson('/chat/ooc/messages', ['message' => 'Hi', 'as' => "c{$character->id}"])
        ->assertUnprocessable()->assertJsonValidationErrors('as');
});

test('approved members with no approved character can still speak as their account in OOC', function () {
    $member = User::factory()->create();

    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Hi', 'as' => 'account'])->assertCreated();
    $this->actingAs($member)->get('/chat/ic')->assertInertia(fn ($page) => $page->where('cannotPost', null)->has('speakAs', 0));
});

test('if staff make an IC channel the default, waiting accounts can\'t speak anywhere', function () {
    ChatChannel::query()->where('slug', 'ooc')->update(['is_default' => false]);
    ChatChannel::query()->where('slug', 'ic')->update(['is_default' => true]);
    $pending = User::factory()->pending()->create();

    $this->actingAs($pending)->postJson('/chat/ooc/messages', ['message' => 'Hi', 'as' => 'account'])->assertForbidden();
    $this->actingAs($pending)->postJson('/chat/ic/messages', ['message' => 'Hi', 'as' => 'account'])->assertForbidden();
});

test('rejected accounts and muted waiting accounts can\'t speak in OOC', function () {
    $rejected = User::factory()->create(['approval_status' => 'rejected']);
    $pending = User::factory()->pending()->create();
    $mod = User::factory()->staff()->create();

    $this->actingAs($rejected)->postJson('/chat/ooc/messages', ['message' => 'Hi', 'as' => 'account'])->assertForbidden();

    $this->actingAs($mod)->postJson('/chat/ooc/restrictions', ['user_id' => $pending->id, 'kind' => 'mute', 'minutes' => 60])->assertOk();
    $this->actingAs($pending)->postJson('/chat/ooc/messages', ['message' => 'Hi', 'as' => 'account'])->assertForbidden();
});

test('a channel can let everyone read but only chosen groups speak', function () {
    $group = Group::factory()->create();
    $channel = ChatChannel::factory()->create(['post_access' => 'groups']);
    DB::table('chat_channel_group_access')->insert(['channel_id' => $channel->id, 'group_id' => $group->id, 'can_view' => true, 'can_post' => true]);
    $member = User::factory()->create();
    $speaker = User::factory()->create();
    $speaker->groups()->attach($group->id);

    $this->actingAs($member)->get($channel->url())->assertOk();
    $this->actingAs($member)->postJson("{$channel->url()}/messages", ['message' => 'Hi', 'as' => 'account'])->assertForbidden();
    $this->actingAs($speaker)->postJson("{$channel->url()}/messages", ['message' => 'Hi', 'as' => 'account'])->assertCreated();
});

test('moderators: staff, the moderate-chat permission, and groups made moderators of a channel', function () {
    $group = Group::factory()->create();
    DB::table('group_permissions')->insert(['group_id' => $group->id, 'permission' => Permission::ModerateChat->value]);
    $chatMod = User::factory()->create();
    $chatMod->groups()->attach($group->id);

    $sceneMods = Group::factory()->create();
    $room = ChatChannel::factory()->create();
    $room->moderatorGroups()->attach($sceneMods->id);
    $roomMod = User::factory()->create();
    $roomMod->groups()->attach($sceneMods->id);
    $ooc = ChatChannel::query()->where('slug', 'ooc')->firstOrFail();
    $access = app(ChatAccess::class);

    expect($access->moderatesChannel(User::factory()->staff()->create(), $ooc))->toBeTrue()
        ->and($access->moderatesChannel($chatMod, $ooc))->toBeTrue()
        ->and($access->moderatesChannel($roomMod, $room))->toBeTrue()
        ->and($access->moderatesChannel($roomMod, $ooc))->toBeFalse()
        ->and($access->moderatesChannel(User::factory()->create(), $ooc))->toBeFalse()
        ->and($roomMod->can('moderate-any'))->toBeTrue();
});

test('moderators mute someone for a set time and remove someone until lifted', function () {
    $mod = User::factory()->staff()->create();
    $member = User::factory()->create();
    $ooc = ChatChannel::query()->where('slug', 'ooc')->firstOrFail();

    $this->actingAs($member)->postJson('/chat/ooc/restrictions', ['user_id' => $mod->id, 'kind' => 'mute', 'minutes' => 15])->assertNotFound();

    $this->actingAs($mod)->postJson('/chat/ooc/restrictions', ['user_id' => $member->id, 'kind' => 'mute'])->assertUnprocessable();
    $this->actingAs($mod)->postJson('/chat/ooc/restrictions', ['user_id' => $member->id, 'kind' => 'mute', 'minutes' => 15, 'reason' => 'Cool off'])->assertOk();

    $this->actingAs($member)->get('/chat/ooc')->assertOk();
    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Hey', 'as' => 'account'])->assertForbidden();

    $this->travel(16)->minutes();
    $this->actingAs($member)->postJson('/chat/ooc/messages', ['message' => 'Back', 'as' => 'account'])->assertCreated();

    $this->actingAs($mod)->postJson('/chat/ooc/restrictions', ['user_id' => $member->id, 'kind' => 'remove'])->assertOk();
    $this->actingAs($member)->get('/chat/ooc')->assertNotFound();
    expect(app(ChatChannelBroadcast::class)->join($member, $ooc->id))->toBeFalse();

    $removal = ChatRestriction::query()->where('kind', 'remove')->firstOrFail();
    $this->actingAs($mod)->postJson("/chat/restrictions/{$removal->id}/lift")->assertOk();
    $this->actingAs($member)->get('/chat/ooc')->assertOk();

    expect(DB::table('moderation_log')->where('chat_channel_id', $ooc->id)->orderBy('id')->pluck('action')->all())
        ->toBe(['chat.mute', 'chat.remove', 'chat.lift']);
});

test('moderators of a channel can\'t be muted or removed there', function () {
    $mod = User::factory()->staff()->create();
    $other = User::factory()->staff()->create();

    $this->actingAs($mod)->postJson('/chat/ooc/restrictions', ['user_id' => $other->id, 'kind' => 'remove'])->assertUnprocessable();
});
