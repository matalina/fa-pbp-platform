<?php

use App\Enums\CharacterStatus;
use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\User;

function searchFor(string $query, ?User $as = null, string $area = 'all', array $extra = []): array
{
    $test = test();
    $as ? $test->actingAs($as) : auth()->logout();

    return $test->get('/search?'.http_build_query(['q' => $query, 'area' => $area, ...$extra]))
        ->assertOk()
        ->inertiaProps('results');
}

function titlesIn(array $results, string $area): array
{
    return collect($results)->firstWhere('key', $area)['items'] ?? [];
}

test('forum posts are found by their words and threads by their titles', function () {
    $author = User::factory()->create();
    $thread = app(PostWriter::class)->startThread($author, Forum::factory()->create(), 'The Last King of Erebos', 'An opening about the kremlin', null);
    app(PostWriter::class)->reply($author, $thread, 'Snow falls on Moscow tonight.', null);

    expect(collect(titlesIn(searchFor('snow moscow'), 'forums'))->pluck('excerpt')->all())->toBe(['Snow falls on Moscow tonight.'])
        ->and(collect(titlesIn(searchFor('erebos'), 'forums'))->pluck('meta.2')->all())->toBe(['First post']);
});

test('the search page needs no login and is not indexed', function () {
    $this->get('/search?q=anything')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn ($page) => $page->component('search/Index')->where('searched', true));
});

test('private forums, hidden posts and NSFW are only found by those who may see them', function () {
    $group = Group::factory()->create();
    $insider = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $insider->groups()->attach($group->id);
    $writer = app(PostWriter::class);
    $writer->startThread($insider, Forum::factory()->privateTo($group)->create(), 'Plans', 'Secretword in the vault', null);
    $public = $writer->startThread($insider, Forum::factory()->create(), 'Open', 'Hiddenword here', null);
    Post::query()->whereKey($public->first_post_id)->update(['visible' => Post::HIDDEN]);
    $writer->startThread($insider, Forum::factory()->create(), 'Mature', 'Nsfwword here', null, ['nsfw' => true]);
    $members = $writer->startThread($insider, Forum::factory()->membersOnly()->create(), 'Members', 'Memberword here', null);

    $outsider = User::factory()->create(['birthdate' => now()->subYears(30)]);
    $minor = User::factory()->create(['birthdate' => now()->subYears(15)]);

    expect(titlesIn(searchFor('secretword', $outsider), 'forums'))->toBe([])
        ->and(titlesIn(searchFor('secretword', $insider), 'forums'))->toHaveCount(1)
        ->and(titlesIn(searchFor('hiddenword', $insider), 'forums'))->toBe([])
        ->and(titlesIn(searchFor('nsfwword', $minor), 'forums'))->toBe([])
        ->and(titlesIn(searchFor('nsfwword', $outsider), 'forums'))->toHaveCount(1)
        ->and(titlesIn(searchFor('nsfwword'), 'forums'))->toBe([])
        ->and(titlesIn(searchFor('memberword'), 'forums'))->toBe([])
        ->and(titlesIn(searchFor('memberword', $minor), 'forums'))->toHaveCount(1);
});

test('filters: forum, posted as, and dates', function () {
    $author = User::factory()->create(['name' => 'Writer']);
    $character = Character::factory()->status(CharacterStatus::Approved)->create(['user_id' => $author->id, 'first_name' => 'Nika', 'last_name' => 'Raskov']);
    $square = Forum::factory()->create();
    $elsewhere = Forum::factory()->create();
    $writer = app(PostWriter::class);
    $writer->startThread($author, $square, 'One', 'Borscht as Nika', $character);
    $writer->startThread($author, $elsewhere, 'Two', 'Borscht as account', null);
    $old = $writer->startThread($author, $elsewhere, 'Three', 'Borscht long ago', null);
    Post::query()->whereKey($old->first_post_id)->update(['created_at' => now()->subYears(2)]);

    $viewer = User::factory()->create();
    $count = fn (array $extra) => count(titlesIn(searchFor('borscht', $viewer, 'forums', $extra), 'forums'));

    expect($count([]))->toBe(3)
        ->and($count(['forum' => $square->id]))->toBe(1)
        ->and($count(['by' => 'Nika Raskov']))->toBe(1)
        ->and($count(['by' => 'Writer']))->toBe(2)
        ->and($count(['from' => now()->subMonth()->toDateString()]))->toBe(2)
        ->and($count(['to' => now()->subYear()->toDateString()]))->toBe(1);

    $this->actingAs($viewer)->get('/search?q=borscht&by=Nobody+Here')->assertInertia(fn ($page) => $page->where('byNotFound', true)->where('results', []));
});

test('characters: only public profiles, never secrets, and owners only for members', function () {
    $owner = User::factory()->create(['name' => 'Playerone']);
    Character::factory()->status(CharacterStatus::Approved)->create([
        'user_id' => $owner->id, 'first_name' => 'Ilya', 'last_name' => 'Petrov', 'occupation' => 'Firedancer', 'secrets' => 'Moonsecret',
    ]);
    Character::factory()->status(CharacterStatus::Draft)->create(['first_name' => 'Draft', 'last_name' => 'Firedancer', 'occupation' => 'Firedancer']);

    $guest = titlesIn(searchFor('firedancer'), 'characters');
    expect(collect($guest)->pluck('title')->all())->toBe(['Ilya Petrov'])
        ->and(collect($guest[0]['meta'])->implode(' '))->not->toContain('Playerone')
        ->and(titlesIn(searchFor('moonsecret', $owner), 'characters'))->toBe([]);

    $member = titlesIn(searchFor('firedancer', User::factory()->create()), 'characters');
    expect($member[0]['meta'])->toContain('Character of Playerone');

    // Filtering characters by their player is for members only.
    expect(titlesIn(searchFor('firedancer', null, 'characters', ['by' => 'Playerone']), 'characters'))->toBe([]);
});

test('accounts: approved members by name, not pending sign-ups or deleted members', function () {
    User::factory()->create(['name' => 'Zara Volkova']);
    User::factory()->pending()->create(['name' => 'Zara Pending']);
    User::factory()->create(['name' => 'Zara Gone', 'deleted_member_at' => now()]);

    expect(collect(titlesIn(searchFor('zara'), 'accounts'))->pluck('title')->all())->toBe(['Zara Volkova'])
        ->and(collect(titlesIn(searchFor('volk'), 'accounts'))->pluck('title')->all())->toBe(['Zara Volkova']);
});

test('one area pages through its results', function () {
    $author = User::factory()->create();
    $forum = Forum::factory()->create();

    foreach (range(1, 25) as $i) {
        app(PostWriter::class)->startThread($author, $forum, "Thread {$i}", 'Samovar talk', null);
    }

    $results = searchFor('samovar', null, 'forums', ['page' => 2]);
    expect($results[0]['total'])->toBe(25)->and($results[0]['items'])->toHaveCount(5)->and($results[0]['current'])->toBe(2);

    $all = searchFor('samovar');
    expect(collect($all)->firstWhere('key', 'forums')['items'])->toHaveCount(5);
});
