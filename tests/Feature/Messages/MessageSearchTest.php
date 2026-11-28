<?php

use App\Messages\ConversationWriter;
use App\Models\User;

function searchMessages(string $q, ?User $as, string $area = 'messages'): array
{
    $test = test();
    $as ? $test->actingAs($as) : auth()->logout();
    $results = $test->get('/search?'.http_build_query(['q' => $q, 'area' => $area]))->assertOk()->inertiaProps('results');

    return collect($results)->firstWhere('key', 'messages')['items'] ?? [];
}

test('participants find their private messages by text and by subject', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $conversation = app(ConversationWriter::class)->start($alice, collect([$bob]), 'Operation Firebird', 'Meet at the kremlin gate.');
    app(ConversationWriter::class)->reply($bob, $conversation, 'Bring the samovar.');

    expect(collect(searchMessages('samovar', $bob))->pluck('excerpt')->all())->toBe(['Bring the samovar.'])
        ->and(collect(searchMessages('firebird', $alice))->pluck('title')->all())->toBe(['Operation Firebird'])
        ->and(collect(searchMessages('samovar', $alice))->pluck('meta.1')->all())->toBe(['Private message']);
});

test('nobody else finds them: not other members, not staff, not visitors, not people who left', function () {
    [$alice, $bob, $cara] = User::factory()->count(3)->create();
    $staff = User::factory()->staff()->create();
    $conversation = app(ConversationWriter::class)->start($alice, collect([$bob, $cara]), 'Operation Firebird', 'Bring the samovar.');
    app(ConversationWriter::class)->leave($cara, $conversation);

    expect(searchMessages('samovar', User::factory()->create()))->toBe([])
        ->and(searchMessages('samovar', $staff))->toBe([])
        ->and(searchMessages('samovar', $cara))->toBe([])
        ->and(searchMessages('samovar', $bob))->toHaveCount(1);

    // Visitors don't get the area at all, and "everything" leaves it out.
    auth()->logout();
    $this->get('/search?q=samovar&area=all')->assertOk()
        ->assertInertia(fn ($page) => $page->where('areas', fn ($areas) => ! collect($areas)->contains('key', 'messages')));
});

test('"everything" includes your own messages', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    app(ConversationWriter::class)->start($alice, collect([$bob]), 'Plans', 'Bring the samovar.');

    expect(searchMessages('samovar', $bob, 'all'))->toHaveCount(1);
});
