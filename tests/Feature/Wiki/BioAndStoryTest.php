<?php

use App\Characters\StoryList;
use App\Models\Character;
use App\Models\CharacterThread;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Models\WikiPage;
use App\Wiki\PageWriter;
use Inertia\Testing\AssertableInertia as Assert;

test('a character’s owner writes its bio in the block editor; others cannot', function () {
    $owner = User::factory()->create();
    $character = Character::factory()->for($owner, 'owner')->create(['first_name' => 'Mira', 'last_name' => 'Example']);

    $this->actingAs($owner)->get("/characters/{$character->id}/bio/edit")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->component('characters/EditBio')->where('isNew', true));

    $this->actingAs($owner)->put("/characters/{$character->id}/bio", [
        'content' => '<h2>Relationships</h2><p>None yet.</p><div data-type="html"><p>no custom html</p></div>',
    ])->assertRedirect($character->url());

    $bio = WikiPage::query()->find($character->fresh()->bio_page_id);
    expect($bio->kind)->toBe(WikiPage::BIO)
        ->and($bio->slug)->toBeNull()
        ->and($bio->content)->toBe('<h2>Relationships</h2><p>None yet.</p>');

    $this->get($character->url())->assertInertia(fn (Assert $p) => $p
        ->where('bio.html', fn (string $html) => str_contains($html, 'None yet.'))
        ->where('can.editBio', true));

    $this->actingAs(User::factory()->create())->get("/characters/{$character->id}/bio/edit")->assertForbidden();
    $this->get("/characters/{$character->id}/bio/history")->assertOk();
});

test('secrets show to the owner only, never on the bio or to staff', function () {
    $owner = User::factory()->create();
    $character = Character::factory()->for($owner, 'owner')->create(['secrets' => 'A hidden past.']);

    $this->actingAs($owner)->get($character->url())->assertInertia(fn (Assert $p) => $p->where('character.secrets', 'A hidden past.'));
    $this->actingAs(User::factory()->admin()->create())->get($character->url())->assertInertia(fn (Assert $p) => $p->where('character.secrets', null));
});

test('the owner adds and hides threads on the Story list; posts stay as they are', function () {
    $owner = User::factory()->create();
    $character = Character::factory()->for($owner, 'owner')->create();
    $other = Character::factory()->for($owner, 'owner')->create();
    $forum = Forum::factory()->ic()->create();

    $posted = Thread::factory()->create(['forum_id' => $forum->id, 'subject' => 'Posted in']);
    Post::factory()->create(['thread_id' => $posted->id, 'forum_id' => $forum->id, 'user_id' => $owner->id, 'character_id' => $character->id]);
    $npc = Thread::factory()->create(['forum_id' => $forum->id, 'subject' => 'Only an NPC post']);
    Post::factory()->create(['thread_id' => $npc->id, 'forum_id' => $forum->id, 'user_id' => $owner->id, 'character_id' => $character->id]);
    $other_thread = Thread::factory()->create(['forum_id' => $forum->id, 'subject' => 'Written from another character']);
    Post::factory()->create(['thread_id' => $other_thread->id, 'forum_id' => $forum->id, 'user_id' => $owner->id, 'character_id' => $other->id]);

    $this->actingAs($owner)->post("/characters/{$character->id}/story", ['thread' => "/forums/t/{$other_thread->id}"])->assertRedirect();
    $this->actingAs($owner)->post("/characters/{$character->id}/story/{$npc->id}/hide")->assertRedirect();

    $public = app(StoryList::class)->forCharacter(null, $character);
    expect(array_column($public, 'subject'))->toEqualCanonicalizing(['Posted in', 'Written from another character'])
        ->and(collect($public)->firstWhere('id', $other_thread->id)['curation'])->toBe(CharacterThread::ADDED);

    $curator = app(StoryList::class)->forCharacter($owner, $character, curator: true);
    expect(collect($curator)->firstWhere('id', $npc->id)['curation'])->toBe(CharacterThread::HIDDEN);

    // Undo puts it back; nobody else may change the list.
    $this->actingAs($owner)->delete("/characters/{$character->id}/story/{$npc->id}")->assertRedirect();
    $this->actingAs(User::factory()->create())->post("/characters/{$character->id}/story/{$posted->id}/hide")->assertForbidden();

    expect(CharacterThread::query()->count())->toBe(1)
        ->and(Post::query()->where('character_id', $character->id)->count())->toBe(2);
});

test('linked past lives show on the character’s profile', function () {
    $character = Character::factory()->create();
    $life = new WikiPage(['kind' => WikiPage::WIKI]);
    app(PageWriter::class)->save($life, ['title' => 'Ancient Example', 'slug' => 'ancient-example', 'content' => '<p>Long ago.</p>', 'is_past_life' => true, 'past_life_of_id' => $character->id], null);

    $this->get($character->url())->assertInertia(fn (Assert $p) => $p
        ->where('pastLives.0.title', 'Ancient Example'));

    $this->get('/wiki/ancient-example')->assertInertia(fn (Assert $p) => $p
        ->where('page.isPastLife', true)
        ->where('page.pastLifeOf.name', $character->name));
});
