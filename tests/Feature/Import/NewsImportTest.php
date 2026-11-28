<?php

use App\Import\Site\HtmlToMarkdown;
use App\Import\Site\NewsImporter;
use App\Import\Wiki\WikiImportReport;
use App\Import\Wiki\WordPressConverter;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Support\SiteSettings;
use App\Support\UpgradeSummary;
use Illuminate\Support\Collection;

test('old post HTML becomes forum Markdown', function () {
    $md = (new HtmlToMarkdown)->convert(
        '<h2>Sentient</h2><p>A <em>sentient </em>(“feeling”) can <strong>push</strong> emotions. See <a href="/wiki/naga">Naga</a>.</p>'
        .'<blockquote><p>In that moment</p></blockquote><ul><li>One</li><li>Two</li></ul>'
        .'<figure><img src="/storage/uploads/a.jpg" alt="Eye" /></figure><p><u>Note</u> plain text</p>',
    );

    expect($md)->toBe(implode("\n", [
        '## Sentient',
        '',
        'A *sentient* (“feeling”) can **push** emotions. See [Naga](/wiki/naga).',
        '',
        '> In that moment',
        '',
        '- One',
        '- Two',
        '',
        '![Eye](/storage/uploads/a.jpg)',
        '',
        '[u]Note[/u] plain text',
    ]));
});

/**
 * @return Collection<int, stdClass>
 */
function newsPosts(string $content = '<p>The gala begins.</p>'): Collection
{
    return collect([(object) [
        'ID' => 199,
        'post_title' => 'The Baccarat Gala',
        'post_content' => $content,
        'post_author' => 5,
        'post_date_gmt' => '2013-07-22 01:11:59',
    ]]);
}

function runNews(Collection $posts, array $authors): WikiImportReport
{
    $report = new WikiImportReport;
    app(NewsImporter::class)->import($posts, new WordPressConverter(fn () => null, fn () => null), $authors, $report, false);

    return $report;
}

test('News posts become Current Events threads on their old date, as their author', function () {
    $forum = Forum::factory()->create();
    app(SiteSettings::class)->set('current_events_forum', $forum->id);
    $author = User::factory()->create(['name' => 'Ascendancy']);

    $report = runNews(newsPosts(), [5 => $author->id]);

    $thread = Thread::query()->where('wp_post_id', 199)->firstOrFail();
    $post = Post::query()->findOrFail($thread->first_post_id);

    expect($report->counts['news_threads'])->toBe(1)
        ->and($thread->forum_id)->toBe($forum->id)
        ->and($thread->subject)->toBe('The Baccarat Gala')
        ->and($thread->user_id)->toBe($author->id)
        ->and($thread->character_id)->toBeNull()
        ->and($thread->created_at->toDateTimeString())->toBe('2013-07-22 01:11:59')
        ->and($post->message)->toBe('The gala begins.')
        ->and($post->format)->toBe(Post::FORMAT_MIXED)
        ->and($forum->fresh()->threads)->toBe(1);
});

test('running the news import again updates in place, but never a post edited on the site', function () {
    $forum = Forum::factory()->create();
    app(SiteSettings::class)->set('current_events_forum', $forum->id);
    $author = User::factory()->create();

    runNews(newsPosts(), [5 => $author->id]);
    runNews(newsPosts('<p>The gala goes on.</p>'), [5 => $author->id]);

    $thread = Thread::query()->where('wp_post_id', 199)->firstOrFail();
    expect(Thread::query()->where('wp_post_id', 199)->count())->toBe(1)
        ->and(Post::query()->find($thread->first_post_id)->message)->toBe('The gala goes on.');

    Post::query()->whereKey($thread->first_post_id)->update(['message' => 'Edited here', 'edited_at' => now()]);
    $report = runNews(newsPosts('<p>Changed again.</p>'), [5 => $author->id]);

    expect(Post::query()->find($thread->first_post_id)->message)->toBe('Edited here')
        ->and($report->counts['news_kept_as_edited'])->toBe(1);
});

test('the upgrade check names the right admins and site editors', function () {
    config(['fa-import.uids.admins' => [1, 13], 'fa-import.uids.site_editors' => [109]]);
    $owner = User::factory()->admin()->create(['name' => 'akddev', 'mybb_uid' => 1]);
    $staffLogin = User::factory()->admin()->create(['name' => 'Ascendancy']);
    Character::factory()->create(['id' => 13, 'user_id' => $staffLogin->id]);
    $editor = User::factory()->create(['name' => 'Thalia', 'mybb_uid' => 109]);

    $roles = app(UpgradeSummary::class)->roles();
    expect($roles['problems'])->toContain("Thalia should edit the wiki and site pages but can't.")
        ->and(collect($roles['problems'])->filter(fn ($p) => str_contains($p, 'admin'))->all())->toBe([]);

    $extra = User::factory()->admin()->create(['name' => 'Stray']);
    expect(app(UpgradeSummary::class)->roles()['problems'])
        ->toContain("Stray is an admin but isn't one of the admin logins in config/fa-import.php.");
});

test('the upgrade stops before changing anything when the old databases are missing', function () {
    config(['fa-import.wordpress.connection' => null]);

    $this->artisan('fa:upgrade')->assertFailed();
});
