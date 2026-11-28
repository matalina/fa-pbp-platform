<?php

use App\Import\Wiki\WikiImporter;
use App\Import\Wiki\WikiSource;
use App\Import\Wiki\WordPressConverter;
use App\Models\Character;
use App\Models\CharacterThread;
use App\Models\Comment;
use App\Models\Forum;
use App\Models\Group;
use App\Models\ImportMatch;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Models\WikiPage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * A made-up WordPress wiki shaped like the real one: categories, a
 * setting page with a cover and gallery, a character page, a past life
 * and a Mythos post.
 */
const PNG = "\x89PNG\r\n\x1A\n0000IHDR";

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Http::fake([
        'thefirstage.org/wp-content/uploads/*' => Http::response(PNG, 200, ['Content-Type' => 'image/png']),
        '*' => Http::response('', 404),
    ]);

    config([
        'database.connections.wp_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'fa-import.wordpress.connection' => 'wp_fake',
    ]);

    $wp = Schema::connection('wp_fake');
    $wp->create('wp_users', function (Blueprint $t) {
        $t->id('ID');
        $t->string('user_login');
        $t->string('user_email');
        $t->string('display_name');
    });
    $wp->create('wp_posts', function (Blueprint $t) {
        $t->id('ID');
        foreach (['post_title', 'post_name', 'post_status', 'post_type'] as $c) {
            $t->string($c);
        }
        $t->longText('post_content');
        $t->text('post_excerpt')->default('');
        $t->unsignedBigInteger('post_author')->default(0);
        foreach (['post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt'] as $c) {
            $t->dateTime($c)->default('2024-01-02 03:04:05');
        }
    });
    $wp->create('wp_postmeta', function (Blueprint $t) {
        $t->id('meta_id');
        $t->unsignedBigInteger('post_id');
        $t->string('meta_key');
        $t->longText('meta_value');
    });
    $wp->create('wp_terms', function (Blueprint $t) {
        $t->id('term_id');
        $t->string('name');
        $t->string('slug');
    });
    $wp->create('wp_term_taxonomy', function (Blueprint $t) {
        $t->id('term_taxonomy_id');
        $t->unsignedBigInteger('term_id');
        $t->string('taxonomy');
        $t->text('description')->default('');
        $t->unsignedBigInteger('parent')->default(0);
    });
    $wp->create('wp_term_relationships', function (Blueprint $t) {
        $t->unsignedBigInteger('object_id');
        $t->unsignedBigInteger('term_taxonomy_id');
    });

    $db = DB::connection('wp_fake');
    $term = function (int $id, string $name, string $slug, int $parent = 0, string $taxonomy = 'wiki_cats') use ($db) {
        $db->table('wp_terms')->insert(['term_id' => $id, 'name' => $name, 'slug' => $slug]);
        $db->table('wp_term_taxonomy')->insert(['term_taxonomy_id' => $id, 'term_id' => $id, 'taxonomy' => $taxonomy, 'parent' => $parent]);
    };
    $term(1, 'Locations', 'locations');
    $term(2, 'Characters - 1st Age', 'characters');
    $term(3, 'Previous Ages', 'previous-ages');
    $term(4, 'Past Life - 2nd Age', 'past-life-2nd', 3);
    $term(5, 'Mythos', 'mythos', 0, 'category');
    $term(6, 'Bestiary', 'bestiary');

    $this->editor = User::factory()->create(['email' => 'editor@example.test', 'name' => 'Editor']);
    Group::wikiEditors()->members()->attach($this->editor);
    $db->table('wp_users')->insert(['ID' => 7, 'user_login' => 'editor', 'user_email' => 'editor@example.test', 'display_name' => 'Editor']);

    $this->player = User::factory()->create();
    $this->character = Character::factory()->for($this->player, 'owner')->create(['first_name' => 'Zora', 'last_name' => 'Example']);
    $this->noWiki = Character::factory()->for($this->player, 'owner')->create(['first_name' => 'Quill', 'last_name' => 'Example']);

    $forum = Forum::factory()->create();
    $this->thread = Thread::factory()->create(['forum_id' => $forum->id, 'subject' => 'Quill Example']);
    $post = Post::factory()->create(['thread_id' => $this->thread->id, 'forum_id' => $forum->id, 'user_id' => $this->player->id, 'character_id' => $this->noWiki->id, 'message' => 'Quill Example

[b]Age:[/b] 29
[b]Origin:[/b] Kazan
Birthday: March 3

[b]Psychological Description:[/b] Quiet and careful.

[b]Current Strength:[/b] 12

[b]Biography:[/b]
Quill grew up by the river.
Later the city called.']);
    $this->thread->forceFill(['first_post_id' => $post->id])->save();
    $this->noWiki->forceFill(['bio_thread_id' => $this->thread->id])->save();
    $this->hidden = Thread::factory()->create(['forum_id' => Forum::factory()->create()->id]);
    config(['fa-import.forums.keep_character_forums' => [$forum->id]]);
    $this->bioForum = $forum;

    // Zora has a wiki page and a bio thread with a reply; an NPC has only a thread.
    $this->zoraThread = Thread::factory()->create(['forum_id' => $forum->id, 'subject' => 'Zora Example']);
    $first = Post::factory()->create(['thread_id' => $this->zoraThread->id, 'forum_id' => $forum->id, 'user_id' => $this->player->id, 'character_id' => $this->character->id, 'message' => "[b]Occupation:[/b] Archivist\n[b]Mother:[/b] Unknown"]);
    $this->reply = Post::factory()->create(['thread_id' => $this->zoraThread->id, 'forum_id' => $forum->id, 'user_id' => $this->editor->id, 'character_id' => null, 'message' => 'Approved, welcome!']);
    $this->zoraThread->forceFill(['first_post_id' => $first->id])->save();
    $this->character->forceFill(['bio_thread_id' => $this->zoraThread->id])->save();

    $this->npcThread = Thread::factory()->create(['forum_id' => $forum->id, 'subject' => 'Old Barkeep (NPC)']);
    $npcPost = Post::factory()->create(['thread_id' => $this->npcThread->id, 'forum_id' => $forum->id, 'user_id' => $this->player->id, 'character_id' => null, 'message' => 'Runs the bar by the river.']);
    $this->npcThread->forceFill(['first_post_id' => $npcPost->id])->save();

    $page = function (int $id, string $title, string $slug, string $content, array $terms, string $type = 'yada_wiki') use ($db) {
        $db->table('wp_posts')->insert(['ID' => $id, 'post_title' => $title, 'post_name' => $slug, 'post_status' => 'publish', 'post_type' => $type, 'post_content' => $content, 'post_author' => 7]);

        foreach ($terms as $t) {
            $db->table('wp_term_relationships')->insert(['object_id' => $id, 'term_taxonomy_id' => $t]);
        }
    };

    $page(100, 'Moscow', 'moscow',
        '<!-- wp:cover {"url":"https://thefirstage.org/wp-content/uploads/2023/01/city.jpg"} --><div class="wp-block-cover"><img class="wp-block-cover__image-background" src="https://thefirstage.org/wp-content/uploads/2023/01/city.jpg" alt="" data-object-position="50% 30%"/><div class="wp-block-cover__inner-container"><p></p></div></div><!-- /wp:cover -->'
        .'<!-- wp:paragraph --><p>A strange city. See <a href="https://thefirstage.org/wiki/zora-example/">Zora</a>.</p><!-- /wp:paragraph -->'
        .'<!-- wp:jetpack/tiled-gallery --><div class="wp-block-jetpack-tiled-gallery"><img data-url="http://thefirstage.org/wp-content/uploads/2023/01/a.jpg" src="https://i0.wp.com/thefirstage.org/wp-content/uploads/2023/01/a.jpg?resize=300"/><img src="https://i2.wp.com/thefirstage.org/wp-content/uploads/2023/01/b.png"/></div><!-- /wp:jetpack/tiled-gallery -->',
        [1]);
    $page(101, 'Zora Example', 'zora-example',
        '<!-- wp:paragraph --><p>Zora’s story.</p><!-- /wp:paragraph -->[character-story char="'.$this->character->id.'" exclude="'.$this->hidden->id.',"]',
        [2]);
    $page(102, 'Elder Zora', 'elder-zora',
        '<!-- wp:paragraph --><p>An ancient life.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Current Incarnation: Zora Example</p><!-- /wp:paragraph -->',
        [4]);
    $page(103, 'Bannik', 'bannik',
        '<div style="width:33%; float: right"><strong>Other names:</strong> none known.<br><strong>Origin:</strong> Russia</div>'."\n\n<strong>Lore:</strong> A bathhouse spirit.",
        [6]);
    $page(200, 'Bathhouse Bannik', 'bathhouse-bannik',
        '<!-- wp:paragraph --><p>A bathhouse spirit.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Only the post knows this.</p><!-- /wp:paragraph -->',
        [5], 'post');
});

test('the converter turns WordPress blocks into our blocks', function () {
    $images = ['https://thefirstage.org/wp-content/uploads/2023/01/a.jpg' => '/storage/a.jpg'];
    $converter = new WordPressConverter(fn (string $u) => $images[$u] ?? null, fn (string $h) => null);

    $out = $converter->convert('<!-- wp:jetpack/tiled-gallery --><div class="wp-block-jetpack-tiled-gallery"><img data-url="http://thefirstage.org/wp-content/uploads/2023/01/a.jpg" src="https://i0.wp.com/x.jpg"/></div><!-- /wp:jetpack/tiled-gallery --><!-- wp:themeisle-blocks/advanced-heading --><h2 class="x"><strong>Life</strong></h2><!-- /wp:themeisle-blocks/advanced-heading -->[character-story char="5" exclude="9,10,"]');

    expect($out['html'])->toContain('<div data-type="gallery"><img src="/storage/a.jpg" alt /></div>')
        ->toContain('<h2><strong>Life</strong></h2>')
        ->and($out['stories'])->toBe([['character' => 5, 'exclude' => [9, 10]]])
        ->and(WordPressConverter::normaliseMedia('https://i1.wp.com/thefirstage.org/wp-content/uploads/x-300x200.jpg?resize=1'))
        ->toBe('https://thefirstage.org/wp-content/uploads/x-300x200.jpg');
});

test('the import brings the wiki across: pages, images, bios, past lives and Mythos', function () {
    $report = app(WikiImporter::class)->run(WikiSource::fromConfig());

    // Pages and categories, credited to the WordPress author's login.
    $moscow = WikiPage::query()->where('slug', 'moscow')->sole();
    expect($moscow->categories->pluck('name')->all())->toBe(['Locations'])
        ->and($moscow->updated_by)->toBe($this->editor->id)
        ->and($moscow->revisions()->sole()->is_import)->toBeTrue()
        ->and($moscow->content)->toContain('data-type="cover"')
        ->toContain('data-type="gallery"')
        ->toContain('href="/wiki/zora-example"')
        ->not->toContain('wp.com')
        ->not->toContain('thefirstage.org/wp-content');

    // Images were downloaded into the library.
    expect($report->get('images_local'))->toBe(3);

    // The character page became Zora's bio; its old address leads to her profile.
    $zora = $this->character->fresh();
    expect(WikiPage::query()->find($zora->bio_page_id)?->content)->toContain('Zora’s story.')
        ->and($zora->legacy_wiki_slug)->toBe('zora-example')
        ->and(ImportMatch::query()->where('kind', ImportMatch::WIKI_PAGE)->sole()->status)->toBe(ImportMatch::AUTO);
    $this->get('/wiki/zora-example')->assertRedirect($zora->url());

    // The story app's excluded thread is hidden from her Story.
    expect(CharacterThread::query()->where('character_id', $zora->id)->sole()->thread_id)->toBe($this->hidden->id);

    // Quill has no wiki page: the bio starts from the bio thread.
    // What fits a field fills it; the rest becomes the bio page.
    $quill = $this->noWiki->fresh();
    expect($quill->age)->toBe('29')
        ->and($quill->origin)->toBe('Kazan')
        ->and($quill->psychological_description)->toBe('Quiet and careful.')
        ->and($quill->current_strength)->toBe(12)
        ->and($quill->is_channeler)->toBeTrue()
        ->and($report->get('profile_fields_filled_from_threads'))->toBe(5)
        ->and(WikiPage::query()->find($quill->bio_page_id)?->content)->toContain('Quill grew up by the river.')
        ->toContain('Birthday')
        ->not->toContain('Kazan')
        ->not->toContain('Biography');

    // The past life names Zora exactly, so it links.
    $elder = WikiPage::query()->where('slug', 'elder-zora')->sole();
    expect($elder->is_past_life)->toBeTrue()
        ->and($elder->past_life_of_id)->toBe($zora->id);

    // The old floated box became Quick facts; the Mythos post added only what the page lacked.
    $bannik = WikiPage::query()->where('slug', 'bannik')->sole();
    expect($bannik->content)->toContain('data-type="quick-facts"')
        ->toContain('<dt>Origin</dt><dd>Russia</dd>')
        ->toContain('Only the post knows this.')
        ->and(substr_count($bannik->content, 'A bathhouse spirit.'))->toBe(1);

    // A second run changes nothing and keeps staff choices.
    ImportMatch::query()->where('kind', ImportMatch::PAST_LIFE)->update(['status' => ImportMatch::IGNORED, 'character_id' => null]);
    app(WikiImporter::class)->run(WikiSource::fromConfig());

    expect(WikiPage::query()->where('kind', '!=', WikiPage::SITE)->count())->toBe(6)
        ->and($elder->fresh()->past_life_of_id)->toBeNull()
        ->and($moscow->revisions()->count())->toBe(1)
        ->and(substr_count($bannik->fresh()->content, 'Only the post knows this.'))->toBe(1);
});

test('bios move onto characters and the Biographies forum is archived', function () {
    app(WikiImporter::class)->run(WikiSource::fromConfig());
    $zora = $this->character->fresh();

    // The thread filled the empty field; what had no field joined the wiki bio.
    expect($zora->occupation)->toBe('Archivist')
        ->and(WikiPage::query()->find($zora->bio_page_id)->content)->toContain('Zora’s story.')
        ->toContain('From the original application')
        ->toContain('Mother');

    // The reply is a comment on Zora; the NPC bio is a wiki page in NPCs.
    $comment = Comment::query()->where('from_post_id', $this->reply->id)->sole();
    expect($comment->commentable_type)->toBe(Comment::CHARACTER)
        ->and($comment->commentable_id)->toBe($zora->id)
        ->and($comment->user_id)->toBe($this->editor->id);

    $npc = WikiPage::query()->where('source_thread_id', $this->npcThread->id)->sole();
    expect($npc->title)->toBe('Old Barkeep')
        ->and($npc->categories->pluck('slug')->all())->toBe(['npcs'])
        ->and($npc->content)->toContain('Runs the bar');

    // Members are sent from the old threads to where they went; staff still see them.
    expect($this->bioForum->fresh()->is_archived)->toBeTrue();
    $this->actingAs($this->player)->get($this->zoraThread->url())->assertRedirect($zora->url());
    $this->actingAs($this->player)->get($this->npcThread->url())->assertRedirect('/wiki/'.$npc->slug);
    $this->actingAs(User::factory()->staff()->create())->get($this->zoraThread->url())->assertOk();

    // A second run adds nothing twice.
    app(WikiImporter::class)->run(WikiSource::fromConfig());
    expect(Comment::query()->count())->toBe(1)
        ->and(WikiPage::query()->where('source_thread_id', $this->npcThread->id)->count())->toBe(1)
        ->and(substr_count(WikiPage::query()->find($zora->bio_page_id)->content, 'From the original application'))->toBe(1);
});

test('pages edited on the site are never overwritten by a re-run', function () {
    app(WikiImporter::class)->run(WikiSource::fromConfig());
    $moscow = WikiPage::query()->where('slug', 'moscow')->sole();

    $this->actingAs($this->editor)->put('/wiki/moscow', ['title' => 'Moscow', 'slug' => 'moscow', 'content' => '<p>Rewritten on the site.</p>'])->assertRedirect();
    app(WikiImporter::class)->run(WikiSource::fromConfig());

    expect($moscow->fresh()->content)->toBe('<p>Rewritten on the site.</p>');
});

test('staff see who goes with whom and confirm a past life in a click', function () {
    app(WikiImporter::class)->run(WikiSource::fromConfig());
    $staff = User::factory()->staff()->create();
    $match = ImportMatch::query()->where('kind', ImportMatch::PAST_LIFE)->sole();

    $this->actingAs($staff)->get('/staff/import-review/characters?show=all')->assertOk();

    $this->actingAs($staff)->post("/staff/import-review/matches/{$match->id}", ['action' => 'confirm', 'character_id' => $this->noWiki->id])->assertRedirect();

    expect(WikiPage::query()->where('slug', 'elder-zora')->sole()->past_life_of_id)->toBe($this->noWiki->id);
});
