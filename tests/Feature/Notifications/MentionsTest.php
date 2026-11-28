<?php

use App\Enums\CharacterStatus;
use App\Enums\NotificationKind;
use App\Formatting\PostFormatter;
use App\Forums\PostWriter;
use App\Mentions\Mentions;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;
use App\Models\UserNotification;

function mentionable(): array
{
    $owner = User::factory()->create(['name' => 'Ownerperson']);
    $character = Character::factory()->status(CharacterStatus::Approved)->create([
        'user_id' => $owner->id, 'first_name' => 'Laszlo', 'last_name' => 'Kádár', 'name' => 'Laszlo Kádár', 'alias_name' => 'The Hungarian', 'alias_key' => 'the hungarian',
    ]);

    return [$owner, $character];
}

function renderedPost(Post $post): string
{
    return app(PostFormatter::class)->renderPosts([$post->fresh()])[$post->id];
}

test('the autocomplete matches first names, full names, any word and aliases', function () {
    [, $character] = mentionable();
    $account = User::factory()->create(['name' => 'Lasagna Fan']);
    Character::factory()->status(CharacterStatus::Draft)->create(['name' => 'Laszlo Draft', 'first_name' => 'Laszlo']);
    $me = User::factory()->create();

    foreach (['las', 'Laszlo K', 'kád', 'the hung'] as $typed) {
        $this->actingAs($me)->getJson('/mentions/suggest?q='.urlencode($typed))
            ->assertOk()
            ->assertJsonFragment(['kind' => 'character', 'id' => $character->id, 'insert' => "@\"Laszlo Kádár\"#c{$character->id}"]);
    }

    $results = $this->actingAs($me)->getJson('/mentions/suggest?q=las')->json('results');
    expect(collect($results)->pluck('name')->all())->toContain('Lasagna Fan')
        ->not->toContain('Laszlo Draft');
});

test('guests cannot use the autocomplete', function () {
    $this->getJson('/mentions/suggest?q=a')->assertUnauthorized();
});

test('typing an exact name saves the mention by id, and pages show the current name', function () {
    [$owner, $character] = mentionable();
    $author = User::factory()->create();
    $thread = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', "Hello @Laszlo Kádár, and @{$owner->name}! Not @nobody here.", null);
    $post = Post::findOrFail($thread->first_post_id);

    expect($post->message)->toBe("Hello @\"Laszlo Kádár\"#c{$character->id}, and @\"Ownerperson\"#a{$owner->id}! Not @nobody here.");

    $character->forceFill(['name' => 'Laszlo Kovács', 'last_name' => 'Kovács'])->save();
    $html = renderedPost($post);

    expect($html)->toContain('>@Laszlo Kovács</a>')
        ->toContain('href="'.$character->fresh()->url().'"')
        ->toContain('href="'.$owner->profileUrl().'"');
});

test('an alias typed exactly is a mention too, and text in code is left alone', function () {
    [, $character] = mentionable();

    $text = app(Mentions::class)->normalise('@The Hungarian waves. [code]@The Hungarian[/code]');

    expect($text)->toBe("@\"Laszlo Kádár\"#c{$character->id} waves. [code]@The Hungarian[/code]");
});

test('a mention of a character tells its owner; of an account, the account', function () {
    [$owner, $character] = mentionable();
    $friend = User::factory()->create(['name' => 'Friendly']);
    $author = User::factory()->create();

    app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', "@\"x\"#c{$character->id} meets @Friendly", null);

    $ownerNote = UserNotification::where('user_id', $owner->id)->firstOrFail();
    expect($ownerNote->kind)->toBe(NotificationKind::Mention)
        ->and($ownerNote->character_id)->toBe($character->id)
        ->and(UserNotification::where('user_id', $friend->id)->where('kind', NotificationKind::Mention)->count())->toBe(1);

    $this->actingAs($owner)->get('/notifications/recent')
        ->assertJsonPath('items.0.text', "{$author->name} mentioned Laszlo Kádár in Scene");
});

test('mentions in private areas only reach people who can see them', function () {
    [$owner, $character] = mentionable();
    $group = Group::factory()->create();
    $author = User::factory()->create();
    $author->groups()->attach($group->id);

    app(PostWriter::class)->startThread($author, Forum::factory()->privateTo($group)->create(), 'Secret', "@\"x\"#c{$character->id}", null);

    expect(UserNotification::where('user_id', $owner->id)->count())->toBe(0);
});

test('mentions inside a quote do not notify again', function () {
    [$owner, $character] = mentionable();
    $author = User::factory()->create();

    app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', "[quote]@\"x\"#c{$character->id}[/quote] Indeed.", null);

    expect(UserNotification::where('user_id', $owner->id)->count())->toBe(0);
});

test('editing a post tells only people newly mentioned', function () {
    [$owner, $character] = mentionable();
    $other = User::factory()->create(['name' => 'Newcomer']);
    $author = User::factory()->create();
    $thread = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', "@\"x\"#c{$character->id}", null);
    $post = Post::findOrFail($thread->first_post_id);

    app(PostWriter::class)->edit($author, $post, "@\"x\"#c{$character->id} and @Newcomer");

    expect(UserNotification::where('user_id', $owner->id)->count())->toBe(1)
        ->and(UserNotification::where('user_id', $other->id)->count())->toBe(1);
});

test('a mention of a character that is not public shows unlinked', function () {
    $draft = Character::factory()->status(CharacterStatus::Draft)->create(['name' => 'Hidden One']);
    $author = User::factory()->create();
    $thread = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'Scene', "@\"Typed\"#c{$draft->id}", null);

    $html = renderedPost(Post::findOrFail($thread->first_post_id));

    expect($html)->toContain('<span class="fa-mention">@Typed</span>')->not->toContain('Hidden One');
});

test('the preview link goes to the profile', function () {
    [$owner, $character] = mentionable();

    $this->get("/mentions/c/{$character->id}")->assertRedirect($character->url());
    $this->get("/mentions/a/{$owner->id}")->assertRedirect($owner->profileUrl());
    $this->get('/mentions/c/999999')->assertNotFound();
});
