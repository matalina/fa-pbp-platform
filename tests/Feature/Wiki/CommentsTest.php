<?php

use App\Models\Character;
use App\Models\Comment;
use App\Models\User;
use App\Models\WikiPage;
use App\Wiki\PageWriter;
use Inertia\Testing\AssertableInertia as Assert;

test('members comment on a character as themselves or their own character', function () {
    $character = Character::factory()->create();
    $member = User::factory()->create();
    $mine = Character::factory()->for($member, 'owner')->create();

    $this->actingAs($member)->post('/comments', [
        'target' => "character:{$character->id}",
        'message' => '[b]Welcome[/b] to Moscow.',
        'identity' => "character:{$mine->id}",
    ])->assertRedirect();

    $comment = Comment::sole();
    expect($comment->character_id)->toBe($mine->id)->and($comment->user_id)->toBe($member->id);

    $this->get($character->url())->assertInertia(fn (Assert $p) => $p
        ->where('comments.items.0.author.name', $mine->name)
        ->where('comments.items.0.html', fn (string $html) => str_contains($html, '<b>Welcome</b>') || str_contains($html, '<strong>Welcome</strong>')));

    // Someone else's character can't be used; visitors and pending members can't comment.
    $this->actingAs($member)->post('/comments', [
        'target' => "character:{$character->id}", 'message' => 'x', 'identity' => "character:{$character->id}",
    ])->assertSessionHasErrors('identity');
    $this->actingAs(User::factory()->pending()->create())->post('/comments', [
        'target' => "character:{$character->id}", 'message' => 'x', 'identity' => 'account',
    ])->assertForbidden();
    expect(Comment::query()->count())->toBe(1);
});

test('wiki pages take comments too; authors edit, moderators delete', function () {
    $page = new WikiPage(['kind' => WikiPage::WIKI]);
    app(PageWriter::class)->save($page, ['title' => 'Kremlin', 'slug' => 'kremlin', 'content' => '<p>Walls.</p>'], null);
    $author = User::factory()->create();

    $this->actingAs($author)->post('/comments', ['target' => "wiki_page:{$page->id}", 'message' => 'Lovely page.', 'identity' => 'account'])->assertRedirect();
    $comment = Comment::sole();

    $this->actingAs($author)->put("/comments/{$comment->id}", ['message' => 'Lovely page!'])->assertRedirect();
    expect($comment->fresh()->message)->toBe('Lovely page!')->and($comment->fresh()->edited_at)->not->toBeNull();

    $this->actingAs(User::factory()->create())->delete("/comments/{$comment->id}")->assertForbidden();
    $this->actingAs(User::factory()->staff()->create())->delete("/comments/{$comment->id}")->assertRedirect();
    expect(Comment::query()->count())->toBe(0);

    $this->get('/wiki/kremlin')->assertInertia(fn (Assert $p) => $p->where('comments.items', []));
});
