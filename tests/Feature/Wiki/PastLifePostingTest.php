<?php

use App\Forums\PostingIdentity;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Models\WikiPage;
use App\Wiki\PageWriter;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->character = Character::factory()->for($this->owner, 'owner')->create([
        'first_name' => 'Nova', 'last_name' => 'Example', 'speech_color_dark' => 'lightgreen',
    ]);
    $this->life = new WikiPage(['kind' => WikiPage::WIKI]);
    app(PageWriter::class)->save($this->life, [
        'title' => 'Elder Example', 'slug' => 'elder-example', 'content' => '<p>Once.</p>',
        'is_past_life' => true, 'past_life_of_id' => $this->character->id, 'past_life_avatar' => '/storage/uploads/elder.jpg',
    ], null);
    $this->pastLives = Forum::factory()->ic()->create(['allows_past_lives' => true]);
    $this->elsewhere = Forum::factory()->ic()->create();
});

test('past lives are in the post-as menu only in the Past Lives forum, for the owner', function () {
    $identities = app(PostingIdentity::class);

    expect(array_column($identities->options($this->owner, forum: $this->pastLives), 'value'))->toContain("pastlife:{$this->life->id}")
        ->and(array_column($identities->options($this->owner, forum: $this->elsewhere), 'value'))->not->toContain("pastlife:{$this->life->id}")
        ->and(array_column($identities->options(User::factory()->create(), forum: $this->pastLives), 'value'))->not->toContain("pastlife:{$this->life->id}");
});

test('a post as a past life belongs to the character and shows the past life', function () {
    $this->actingAs($this->owner)->post("/forums/{$this->pastLives->id}/threads", [
        'subject' => 'Memories',
        'message' => '[speech]I remember.[/speech]',
        'identity' => "pastlife:{$this->life->id}",
    ])->assertRedirect();

    $post = Post::sole();
    expect($post->character_id)->toBe($this->character->id)
        ->and($post->past_life_id)->toBe($this->life->id);

    $this->get(Thread::sole()->url())->assertInertia(fn (Assert $p) => $p
        ->where('posts.0.author.name', 'Elder Example')
        ->where('posts.0.author.avatar', '/storage/uploads/elder.jpg')
        ->where('posts.0.author.pastLifeOf.name', 'Nova Example')
        ->where('posts.0.author.url', '/wiki/elder-example'));
});

test('a past life can’t be posted as outside the Past Lives forum or by someone else', function () {
    $this->actingAs($this->owner)->post("/forums/{$this->elsewhere->id}/threads", [
        'subject' => 'x', 'message' => 'x', 'identity' => "pastlife:{$this->life->id}",
    ])->assertSessionHasErrors('past_life_id');

    $this->actingAs(User::factory()->create())->post("/forums/{$this->pastLives->id}/threads", [
        'subject' => 'x', 'message' => 'x', 'identity' => "pastlife:{$this->life->id}",
    ])->assertSessionHasErrors('identity');

    expect(Post::query()->count())->toBe(0);
});
