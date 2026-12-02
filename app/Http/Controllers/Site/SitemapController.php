<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Middleware\PreviewMode;
use App\Models\Character;
use App\Models\WikiCategory;
use App\Models\WikiPage;
use App\Site\SitePages;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * For search engines: the sitemap of everything public and indexable
 * (the home page, site pages, the wiki and character profiles; the
 * forums are left out, as they're noindex), and robots.txt pointing at it.
 */
class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        $urls = [['/', WikiPage::query()->site()->max('updated_at')]];

        foreach (WikiPage::query()->site()->where('is_draft', false)->where('slug', '!=', SitePages::HOME)->orderBy('slug')->get(['id', 'kind', 'slug', 'updated_at']) as $page) {
            $urls[] = [$page->url(), $page->updated_at];
        }

        $urls[] = ['/wiki', WikiPage::query()->published()->max('updated_at')];
        $urls[] = ['/wiki/all', null];

        foreach (WikiCategory::query()->orderBy('slug')->get(['id', 'slug', 'updated_at']) as $category) {
            $urls[] = [$category->url(), $category->updated_at];
        }

        foreach (WikiPage::query()->published()->orderBy('slug')->get(['id', 'kind', 'slug', 'updated_at']) as $page) {
            $urls[] = [$page->url(), $page->updated_at];
        }

        $urls[] = ['/characters', null];
        $urls[] = ['/characters/statistics', null];
        $urls[] = ['/characters/gods', null];

        foreach (Character::query()->publicProfiles()->orderBy('id')->get() as $character) {
            $urls[] = [$character->url(), $character->updated_at];
        }

        $base = rtrim((string) config('app.url'), '/');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as [$path, $at]) {
            $xml .= '<url><loc>'.htmlspecialchars($base.$path, ENT_XML1).'</loc>'
                .($at !== null ? '<lastmod>'.Carbon::parse($at)->toAtomString().'</lastmod>' : '')
                .'</url>'."\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function robots(): Response
    {
        $base = rtrim((string) config('app.url'), '/');

        // A preview asks every crawler to stay out.
        if (PreviewMode::on()) {
            return response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response("User-agent: *\nDisallow:\n\nSitemap: {$base}/sitemap.xml\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
