<?php

use App\Formatting\Formatter;
use App\Formatting\PostFormatter;
use App\Forums\PostWriter;
use App\Models\Character;
use App\Models\Draft;
use App\Models\Forum;
use App\Models\Post;
use App\Models\User;

function html(string $text, string $format = Post::FORMAT_MYBB, ?int $as = null): string
{
    $formatter = app(PostFormatter::class);

    return $formatter->finish([0 => app(Formatter::class)->render($formatter->parse($text, $format))], [0 => $as])[0];
}

test('the standard MyBB codes render', function () {
    expect(html('[b]B[/b] [i]I[/i] [u]U[/u] [s]S[/s]'))->toBe('<b>B</b> <i>I</i> <u>U</u> <s>S</s>')
        ->and(html('[color=#ff0000]red[/color]'))->toContain('style="color:#ff0000"')
        ->and(html('[size=small]a[/size][size=12]b[/size]'))->toContain('font-size:small')->toContain('font-size:12pt')
        ->and(html('[align=center]x[/align]'))->toContain('text-align:center')
        ->and(html('[font=Courier New]x[/font]'))->toContain('font-family:Courier New')
        ->and(html('[url=https://example.com]site[/url]'))->toContain('href="https://example.com"')
        ->and(html('[img=200x100]https://example.com/a.png[/img]'))->toContain('width="200"')->toContain('height="100"')
        ->and(html('[list][*]one[*]two[/list]'))->toContain('<li>one</li>')
        ->and(html('[hr]'))->toContain('<hr>')
        ->and(html('[code]x[/code]'))->toContain('<code');
});

test('MyBB quotes link to the quoted post', function () {
    expect(html("[quote='Nox Durante' pid='12' dateline='1500000000']hi[/quote]"))
        ->toContain('href="/forums/p/12"')
        ->toContain('Nox Durante wrote:');
});

test('spoilers fold away', function () {
    expect(html('[spoiler=Ending]secret[/spoiler]'))
        ->toContain('<details class="fa-spoiler"><summary>Ending</summary>');
});

test('the four MyBB table codes are not carried over, and HTML never gets through', function () {
    expect(html('[table=50][tr][td]x[/td][/tr][/table]'))->toBe('[table=50][tr][td]x[/td][/tr][/table]')
        ->and(html('<script>alert(1)</script>'))->toBe('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and(html('[url=javascript:alert(1)]x[/url]'))->not->toContain('href="javascript');
});

test('imported posts get no Markdown, new posts do', function () {
    expect(html('*stays* # as typed'))->toBe('*stays* # as typed')
        ->and(html('**bold** and [b]bb[/b]', Post::FORMAT_MIXED))->toContain('<strong>bold</strong>')->toContain('<b>bb</b>');
});

test('YouTube videos are placeholders using the no-cookie player only on play', function () {
    $video = html('[video=youtube]https://www.youtube.com/watch?v=dQw4w9WgXcQ[/video]');
    $ownLine = html("look\nhttps://youtu.be/dQw4w9WgXcQ\nnice");
    $inline = html('inline https://youtu.be/dQw4w9WgXcQ link');

    expect($video)->toContain('data-fa-youtube="dQw4w9WgXcQ"')->not->toContain('<iframe')
        ->and($ownLine)->toContain('data-fa-youtube="dQw4w9WgXcQ"')
        ->and($inline)->not->toContain('data-fa-youtube')->toContain('<a href="https://youtu.be/dQw4w9WgXcQ"');
});

test('character tags use the posting character’s colours, or a named character’s', function () {
    $poster = Character::factory()->create(['speech_color_light' => '#7a2e0e', 'speech_color_dark' => '#ffb38a']);
    $other = Character::factory()->create(['first_name' => 'Laszlo', 'last_name' => 'Kádár', 'speech_color_light' => '#123456', 'speech_color_dark' => '#abcdef']);

    expect(html('[speech]Hi[/speech]', as: $poster->id))->toContain('--fa-cl:#7A2E0E;--fa-cd:#FFB38A')
        ->and(html('[speech=Laszlo Kádár]Hi[/speech]', as: $poster->id))->toContain('--fa-cl:#123456;--fa-cd:#ABCDEF')
        ->and(html("[text={$other->id}]sms[/text]"))->toContain('class="fa-ct fa-text"')->toContain('--fa-cd:#ABCDEF')
        ->and(html('[letter]Dear[/letter]', as: $poster->id))->toContain('fa-letter')
        // Unknown names and the account itself fall back to the theme's text colour.
        ->and(html('[speech=Nobody Here]x[/speech]', as: $poster->id))->not->toContain('style=')
        ->and(html('[speech]x[/speech]'))->not->toContain('style=');
});

test('a renamed character keeps its colour in old posts', function () {
    $user = User::factory()->create();
    $named = Character::factory()->create(['first_name' => 'Old', 'last_name' => 'Name', 'speech_color_dark' => '#abcdef']);
    $thread = app(PostWriter::class)->startThread($user, Forum::factory()->create(), 'x', '[speech=Old Name]x[/speech]', null);

    $named->update(['first_name' => 'New']);
    $html = app(PostFormatter::class)->renderPosts([Post::sole()])[Post::sole()->id];

    expect($html)->toContain('--fa-cd:#ABCDEF');
});

test('[scroll] shows the poster’s name or a handle in their dark colour', function () {
    $poster = Character::factory()->create(['first_name' => 'Ghost', 'last_name' => 'Wire', 'speech_color_light' => '#111111', 'speech_color_dark' => '#00ffcc']);

    $byName = html('[scroll]hello[/scroll]', as: $poster->id);
    $byHandle = html('[scroll handle=ghostwire]hello[/scroll]', as: $poster->id);

    expect($byName)->toContain('class="fa-scroll"')->toContain('Ghost Wire</span>')->toContain('--fa-cd:#00FFCC')
        ->not->toContain('--fa-cl')
        ->and($byHandle)->toContain('ghostwire</span>')->toContain('--fa-cd:#00FFCC');
});

test('the thread page renders posts with the formatter', function () {
    $user = User::factory()->create();
    $thread = app(PostWriter::class)->startThread($user, Forum::factory()->create(), 'x', '[b]Hello[/b]', null);

    $this->get($thread->url())->assertInertia(fn ($page) => $page->where('posts.0.html', '<p><b>Hello</b></p>'));
});

test('the preview script is served and the server preview matches', function () {
    $this->get('/forums/formatter/mixed.js')->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
    $this->get('/forums/formatter/evil.js')->assertNotFound();

    $this->actingAs(User::factory()->create())
        ->postJson('/forums/preview', ['message' => '[b]x[/b]'])
        ->assertJson(['html' => '<p><b>x</b></p>']);
});

test('the preview looks up the characters a post names', function () {
    $character = Character::factory()->create(['first_name' => 'Laszlo', 'last_name' => 'Kádár', 'speech_color_dark' => '#abcdef']);

    $this->actingAs(User::factory()->create())
        ->getJson('/forums/characters/colours?who[]=Laszlo%20K%C3%A1d%C3%A1r&who[]=Nobody')
        ->assertJson(['Laszlo Kádár' => ['id' => $character->id, 'dark' => '#abcdef'], 'Nobody' => null]);
});

test('drafts save themselves, list under the account and go once posted', function () {
    $user = User::factory()->create();
    $forum = Forum::factory()->create();

    $this->actingAs($user)->putJson('/forums/drafts', ['key' => "forum:{$forum->id}", 'subject' => 'Half', 'message' => 'Half written'])
        ->assertOk()->assertJsonStructure(['savedAt']);

    expect(Draft::sole()->message)->toBe('Half written');

    $this->actingAs($user)->get("/forums/{$forum->id}/new")
        ->assertInertia(fn ($page) => $page->where('draft.subject', 'Half'));
    $this->actingAs($user)->get('/forums/drafts')
        ->assertInertia(fn ($page) => $page->component('forums/Drafts')->has('drafts', 1));

    $this->actingAs($user)->post("/forums/{$forum->id}/threads", ['subject' => 'Done', 'message' => 'All of it', 'identity' => 'account']);

    expect(Draft::count())->toBe(0);
});

test('draft keys are checked', function () {
    $this->actingAs(User::factory()->create())
        ->putJson('/forums/drafts', ['key' => '../../etc', 'message' => 'x'])
        ->assertUnprocessable();
});
