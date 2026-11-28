<?php

use App\Characters\CharacterWorkflow;
use App\Enums\CharacterStatus;
use App\Forums\PostWriter;
use App\Jobs\SendDiscordMessage;
use App\Models\Character;
use App\Models\DiscordChannel;
use App\Models\Forum;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const FAKE_WEBHOOK = 'https://discord.com/api/webhooks/123456789012/fake-token-for-tests-only-abcdef';

function discordChannel(array $forums, array $overrides = []): DiscordChannel
{
    $channel = DiscordChannel::create([
        'name' => 'IC activity',
        'webhook_url' => FAKE_WEBHOOK,
        'send_threads' => true,
        'send_posts' => true,
        ...$overrides,
    ]);
    $channel->forums()->sync(array_map(fn (Forum $f) => $f->id, $forums));

    return $channel;
}

// Discord answers 204 (sent) unless a test sets another answer.
beforeEach(function () {
    $this->discordAnswer = [null, 204];
    Http::fake(['discord.com/*' => fn () => Http::response(...$this->discordAnswer)]);
});

test('new threads and replies in chosen public forums go to Discord, with title, poster and link', function () {
    $forum = Forum::factory()->create(['name' => 'Red Square']);
    discordChannel([$forum]);
    $author = User::factory()->create(['name' => 'Poster']);
    $character = Character::factory()->status(CharacterStatus::Approved)->create(['user_id' => $author->id, 'name' => 'Laszlo Kádár', 'first_name' => 'Laszlo', 'last_name' => 'Kádár']);

    $thread = app(PostWriter::class)->startThread($author, $forum, 'The Last King', 'Secret words', $character);
    $reply = app(PostWriter::class)->reply($author, $thread, 'More secret words', null);

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => $r->url() === FAKE_WEBHOOK
        && $r['embeds'][0]['title'] === 'The Last King'
        && $r['embeds'][0]['author']['name'] === 'Laszlo Kádár'
        && str_ends_with($r['embeds'][0]['url'], $thread->url())
        && $r['allowed_mentions'] === ['parse' => []]
        && ! str_contains(json_encode($r->data()), 'Secret words'));
    Http::assertSent(fn (Request $r) => $r['embeds'][0]['author']['name'] === 'Poster'
        && str_ends_with($r['embeds'][0]['url'], $reply->url()));
});

test('members-only and private forums are never sent, even if picked', function () {
    $members = Forum::factory()->membersOnly()->create();
    $group = Group::factory()->create();
    $private = Forum::factory()->privateTo($group)->create();
    $inside = Forum::factory()->in($members)->create();
    $channel = discordChannel([]);
    DB::table('discord_channel_forum')->insert(array_map(fn ($f) => ['discord_channel_id' => $channel->id, 'forum_id' => $f->id], [$members, $private, $inside]));
    $author = User::factory()->create();
    $author->groups()->attach($group->id);

    foreach ([$members, $private, $inside] as $forum) {
        app(PostWriter::class)->startThread($author, $forum, 'Hush', 'x', null);
    }

    Http::assertNothingSent();
});

test('forums not picked, NSFW threads and NSFW posts are not sent', function () {
    $picked = Forum::factory()->create();
    $other = Forum::factory()->create();
    discordChannel([$picked], ['send_posts' => true]);
    $author = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $writer = app(PostWriter::class);

    $writer->startThread($author, $other, 'Elsewhere', 'x', null);
    $nsfw = $writer->startThread($author, $picked, 'Mature', 'x', null, ['nsfw' => true]);
    $writer->reply($author, $nsfw, 'x', null);
    $clean = Forum::factory()->create();
    Http::assertNothingSent();

    $thread = $writer->startThread($author, $picked, 'Fine', 'x', null);
    $writer->reply($author, $thread, 'Mature reply', null, ['nsfw' => true]);

    Http::assertSentCount(1);
});

test('a channel can take threads only, and newly approved characters', function () {
    $forum = Forum::factory()->create();
    discordChannel([$forum], ['send_posts' => false, 'send_characters' => true]);
    $author = User::factory()->create();
    $thread = app(PostWriter::class)->startThread($author, $forum, 'Scene', 'x', null);
    app(PostWriter::class)->reply($author, $thread, 'reply', null);
    Http::assertSentCount(1);

    $character = Character::factory()->status(CharacterStatus::Pending)->create(['user_id' => $author->id]);
    app(CharacterWorkflow::class)->approve($character, User::factory()->staff()->create());

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r) => $r['embeds'][0]['title'] === $character->name
        && $r['embeds'][0]['description'] === 'A new character has been approved.');
});

test('the webhook address is stored encrypted and never sent to the page', function () {
    $staff = User::factory()->staff()->create();
    $forum = Forum::factory()->create();

    $this->actingAs($staff)->post('/staff/discord', [
        'name' => 'OOC', 'webhook_url' => FAKE_WEBHOOK, 'send_threads' => true, 'send_posts' => false, 'forums' => [$forum->id],
    ])->assertRedirect('/staff/discord');

    expect(DB::table('discord_channels')->value('webhook_url'))->not->toContain('fake-token');

    $response = $this->actingAs($staff)->get('/staff/discord')->assertOk();
    expect($response->getContent())->not->toContain('fake-token-for-tests')
        ->and(data_get($response->inertiaProps(), 'channels.0.webhook'))->toBe('…abcdef');
});

test('staff can only pick public forums, and editing keeps the webhook when left blank', function () {
    $staff = User::factory()->staff()->create();
    $public = Forum::factory()->create();
    $members = Forum::factory()->membersOnly()->create();
    $channel = discordChannel([]);

    $this->actingAs($staff)->put("/staff/discord/{$channel->id}", [
        'name' => 'Renamed', 'webhook_url' => '', 'send_threads' => true, 'forums' => [$public->id, $members->id],
    ])->assertRedirect();

    $channel->refresh();
    expect($channel->name)->toBe('Renamed')
        ->and($channel->webhook_url)->toBe(FAKE_WEBHOOK)
        ->and($channel->forums()->pluck('forums.id')->all())->toBe([$public->id]);
});

test('only Discord webhook addresses are accepted', function () {
    $this->actingAs(User::factory()->staff()->create())->post('/staff/discord', [
        'name' => 'Bad', 'webhook_url' => 'https://example.com/hook', 'forums' => [],
    ])->assertSessionHasErrors('webhook_url');
});

test('members who are not staff cannot reach the Discord settings', function () {
    $this->actingAs(User::factory()->create())->get('/staff/discord')->assertForbidden();
});

test('Discord problems are shown to staff without the address', function () {
    $this->discordAnswer = [['message' => 'Unknown Webhook'], 404];
    $forum = Forum::factory()->create();
    $channel = discordChannel([$forum]);

    expect(fn () => (new SendDiscordMessage($channel->id, ['content' => 'x']))->handle())
        ->toThrow(RuntimeException::class, "Channel {$channel->id}: Discord said 404: Unknown Webhook");

    expect($channel->fresh()->last_error)->toBe('Discord said 404: Unknown Webhook');
});
