<?php

namespace App\Site;

use App\Models\WikiPage;
use App\Wiki\PageWriter;
use Illuminate\Support\Facades\Route;

/**
 * The main site's pages: block-editor pages (kind "site") that staff and
 * Site editors edit like wiki pages, at the site's top level (/rules,
 * /get-started). A few always exist: the home page's words, the four
 * section pages under its cards, and the pages every footer links to.
 * Their addresses are fixed; any other site page can be added, renamed
 * and placed in a section.
 */
class SitePages
{
    public const HOME = 'home';

    /** The four sections under the home page's cards, in order: slug => title. */
    public const SECTIONS = [
        'setting' => 'Setting',
        'get-started' => 'Get started',
        'stories' => 'Our game stories',
        'community' => 'Community',
    ];

    /** Pages linked from every page's footer. */
    public const FOOTER = ['rules', 'terms', 'privacy', 'credits'];

    /** Addresses site pages can never take, besides the routes that exist. */
    private const RESERVED = ['pages', 'sitemap', 'robots', 'contact-staff', 'storage', 'build', 'api', 'up', 'home'];

    /**
     * Pages that always exist, with what they start with.
     *
     * @return array<string, array{title: string, summary: string|null, section: string|null, position?: int, content: string}>
     */
    public static function system(): array
    {
        $tbw = fn (string $what) => '<aside data-type="callout" data-label="To be written"><p>'.$what.'</p></aside>';

        return [
            self::HOME => [
                'title' => 'The First Age',
                'summary' => 'A play-by-post role-play in near-future Moscow, where the gods of myth and the forces buried in time are about to be revealed.',
                'section' => null,
                'content' => $tbw('The words under the home page’s title come from this page’s summary. A cover image as the first block becomes the home page’s background.'),
            ],
            'setting' => [
                'title' => 'Setting',
                'summary' => 'Moscow under the Ascendancy, the Atharim, the Ages and how channeling works.',
                'section' => null,
                'content' => $tbw('An introduction to the setting.'),
            ],
            'get-started' => [
                'title' => 'Get started',
                'summary' => 'How to join, the rules, character options and making your first character.',
                'section' => null,
                'content' => $tbw('How to join The First Age.'),
            ],
            'stories' => [
                'title' => 'Our game stories',
                'summary' => 'The story so far, every character, character statistics and the claimed gods.',
                'section' => null,
                'content' => $tbw('An introduction to the story so far.')
                    .'<ul><li><p><a href="/characters">Characters</a>: everyone in the story, with their bios and threads.</p></li>'
                    .'<li><p><a href="/characters/statistics">Character statistics</a></p></li>'
                    .'<li><p><a href="/characters/gods">Claimed gods</a></p></li>'
                    .'<li><p><a href="/forums">The forums</a>, where the story is written.</p></li></ul>',
            ],
            'community' => [
                'title' => 'Community',
                'summary' => 'Chat, Discord, the forums, who’s online and how to reach staff.',
                'section' => null,
                'content' => $tbw('A welcome to the community.')
                    .'<ul><li><p><a href="/chat">Chat</a>: live IC and OOC channels for members.</p></li>'
                    .'<li><p><a href="https://discord.gg/3pmnDdg">Discord</a>: our server.</p></li>'
                    .'<li><p><a href="/forums">The forums</a>: the story and out-of-character talk.</p></li>'
                    .'<li><p><a href="/online">Who’s online</a></p></li>'
                    .'<li><p><a href="/contact-staff">Contact staff</a>: members send a private message; visitors use the contact form.</p></li></ul>',
            ],
            'rules' => [
                'title' => 'Rules',
                'summary' => 'The community rules.',
                'section' => 'get-started',
                'position' => 1,
                'content' => $tbw('The community rules will be published here before the site opens.'),
            ],
            'terms' => [
                'title' => 'Terms of service',
                'summary' => 'The terms for using The First Age, including the content licence.',
                'section' => 'get-started',
                'position' => 9,
                'content' => $tbw('The Terms of Service will be published here before the site opens.')
                    .'<h2>Content licence</h2>'
                    .$tbw('Suggested wording, to be confirmed: You own what you write here. By posting, you give The First Age a permanent, non-exclusive, royalty-free licence to keep, display and reproduce your posts, characters and other contributions on the site and in any of its applications. This licence continues after you delete your account; your personal data is removed, but your contributions stay as part of the shared story, shown as “Deleted member”.'),
            ],
            'privacy' => [
                'title' => 'Privacy',
                'summary' => 'What The First Age stores about you, and why.',
                'section' => null,
                'content' => $tbw('What The First Age stores about you, and why, will be published here before the site opens.')
                    .'<h2>Cookies</h2>'
                    .$tbw('Which cookies the site uses and what each one is for.'),
            ],
            'credits' => [
                'title' => 'Credits',
                'summary' => 'The software, fonts and artwork The First Age is built with, and the people who made it.',
                'section' => null,
                'content' => $tbw('Staff thanks: artists, past staff and contributors.'),
            ],
        ];
    }

    public static function isSystem(string $slug): bool
    {
        return array_key_exists($slug, self::system());
    }

    public static function isSection(string $slug): bool
    {
        return array_key_exists($slug, self::SECTIONS);
    }

    public static function url(string $slug): string
    {
        return $slug === self::HOME ? '/' : '/'.$slug;
    }

    /**
     * Makes the pages that always exist, when they're missing. Their
     * first revision counts as the import's, so the WordPress import may
     * still fill them until someone edits them on the site.
     */
    public static function seedMissing(): int
    {
        $made = 0;

        foreach (self::system() as $slug => $page) {
            if (WikiPage::query()->site()->where('slug', $slug)->exists()) {
                continue;
            }

            $model = new WikiPage(['kind' => WikiPage::SITE]);
            $model->forceFill(['section' => $page['section'], 'position' => $page['position'] ?? 0]);
            app(PageWriter::class)->save($model, [
                'title' => $page['title'],
                'slug' => $slug,
                'summary' => $page['summary'],
                'content' => $page['content'],
            ], null, ['is_import' => true, 'note' => 'Started with placeholder text']);
            $made++;
        }

        return $made;
    }

    /**
     * Addresses a new or renamed site page can't use: the first part of
     * every route the site has, and a few kept back.
     *
     * @return array<int, string>
     */
    public static function reserved(): array
    {
        $taken = self::RESERVED;

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $first = explode('/', trim($route->uri(), '/'))[0];

            if ($first !== '' && ! str_contains($first, '{')) {
                $taken[] = mb_strtolower($first);
            }
        }

        return array_values(array_unique(array_diff($taken, array_keys(self::system()))));
    }
}
