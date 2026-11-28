<?php

use App\Models\ChatCategory;
use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\Group;
use App\Models\User;
use App\Support\SiteSettings;
use Illuminate\Support\Facades\DB;

test('only staff open chat setup', function () {
    $this->actingAs(User::factory()->create())->get('/staff/chat')->assertForbidden();
    $this->actingAs(User::factory()->staff()->create())->get('/staff/chat')->assertOk()
        ->assertInertia(fn ($page) => $page->component('staff/ChatSetup')->has('channels', 2)->has('categories', 2));
});

test('staff add a group channel under a category, with moderators', function () {
    $staff = User::factory()->staff()->create();
    $group = Group::factory()->create();
    $mods = Group::factory()->create();
    $game = ChatCategory::query()->where('name', 'Game')->firstOrFail();

    $this->actingAs($staff)->post('/staff/chat/channels', [
        'name' => 'Scene: Snowbound',
        'category_id' => $game->id,
        'topic' => 'One scene.',
        'is_ic' => true,
        'view_access' => 'groups',
        'post_access' => 'members',
        'view_groups' => [$group->id],
        'post_groups' => [$group->id],
        'moderators' => [$mods->id],
        'bot_enabled' => false,
    ])->assertRedirect('/staff/chat');

    $channel = ChatChannel::query()->where('name', 'Scene: Snowbound')->firstOrFail();
    expect($channel->slug)->toBe('scene-snowbound')
        ->and($channel->is_ic)->toBeTrue()
        ->and($channel->post_access->value)->toBe('groups')
        ->and($channel->bot_enabled)->toBeFalse()
        ->and($channel->moderatorGroups()->pluck('groups.id')->all())->toBe([$mods->id])
        ->and(DB::table('chat_channel_group_access')->where('channel_id', $channel->id)->count())->toBe(1);
});

test('a group channel needs its groups picked', function () {
    $this->actingAs(User::factory()->staff()->create())->post('/staff/chat/channels', [
        'name' => 'Secret', 'view_access' => 'groups', 'post_access' => 'groups', 'view_groups' => [], 'post_groups' => [],
    ])->assertSessionHasErrors(['view_groups', 'post_groups']);
});

test('making another channel the default moves it; the default can\'t be deleted', function () {
    $staff = User::factory()->staff()->create();
    $ooc = ChatChannel::query()->where('slug', 'ooc')->firstOrFail();
    $ic = ChatChannel::query()->where('slug', 'ic')->firstOrFail();

    $this->actingAs($staff)->delete("/staff/chat/channels/{$ooc->id}")->assertSessionHasErrors('channel');

    $this->actingAs($staff)->put("/staff/chat/channels/{$ic->id}", [
        'name' => 'IC', 'category_id' => $ic->category_id, 'is_ic' => true, 'view_access' => 'members', 'post_access' => 'members',
        'is_default' => true, 'bot_enabled' => true,
    ])->assertRedirect();

    expect($ic->refresh()->is_default)->toBeTrue()->and($ooc->refresh()->is_default)->toBeFalse();

    $this->actingAs($staff)->delete("/staff/chat/channels/{$ooc->id}")->assertRedirect();
    expect(ChatChannel::query()->find($ooc->id))->toBeNull();
});

test('admins trim a channel\'s history before a date, after seeing the count; the run is logged', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $ooc = ChatChannel::query()->where('slug', 'ooc')->firstOrFail();
    $ic = ChatChannel::query()->where('slug', 'ic')->firstOrFail();

    foreach ([[$ooc, '2026-01-10'], [$ooc, '2026-03-01'], [$ic, '2026-01-10']] as [$channel, $date]) {
        ChatMessage::query()->forceCreate(['channel_id' => $channel->id, 'kind' => 'message', 'message' => 'x', 'created_at' => $date, 'updated_at' => $date]);
    }

    $this->actingAs(User::factory()->staff()->create())->get('/admin/chat-trim')->assertForbidden();

    $this->actingAs($admin)->get("/admin/chat-trim?channel={$ooc->id}&before=2026-02-01")
        ->assertInertia(fn ($page) => $page->where('preview.count', 1));

    $this->actingAs($admin)->post('/admin/chat-trim', ['channel' => $ooc->id, 'before' => '2026-02-01', 'count' => 5])->assertSessionHasErrors('before');
    $this->actingAs($admin)->post('/admin/chat-trim', ['channel' => $ooc->id, 'before' => '2026-02-01', 'count' => 1])->assertRedirect('/admin/chat-trim');

    expect(ChatMessage::query()->count())->toBe(2)
        ->and(DB::table('moderation_log')->where('action', 'chat.trim')->count())->toBe(1);
});

test('the scheduled trim is off by default, and keeps the chosen months when on', function () {
    $ooc = ChatChannel::query()->where('slug', 'ooc')->firstOrFail();
    ChatMessage::query()->forceCreate(['channel_id' => $ooc->id, 'kind' => 'message', 'message' => 'old', 'created_at' => now()->subMonths(14), 'updated_at' => now()]);
    ChatMessage::query()->forceCreate(['channel_id' => $ooc->id, 'kind' => 'message', 'message' => 'new', 'created_at' => now()->subMonth(), 'updated_at' => now()]);

    $this->artisan('fa:trim-chat')->expectsOutput('Scheduled chat trim is off.')->assertSuccessful();
    expect(ChatMessage::query()->count())->toBe(2);

    app(SiteSettings::class)->set('chat_keep_months', 12);
    $this->artisan('fa:trim-chat')->assertSuccessful();

    expect(ChatMessage::query()->pluck('message')->all())->toBe(['new'])
        ->and(DB::table('moderation_log')->where('action', 'chat.trim')->whereNull('user_id')->count())->toBe(1);
});
