<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\WikiPage;
use App\Site\HomeFeed;
use App\Site\SitePages;
use App\Wiki\WikiAccess;
use App\Wiki\WikiRenderer;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The home page: the hero (its words and background come from the
 * "home" site page), the four section cards, In Game Current Events from
 * the Current Events forum, and the latest forum threads and wiki pages.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request, HomeFeed $feed, WikiRenderer $renderer, WikiAccess $access): Response
    {
        $user = $request->user();
        $pages = WikiPage::query()->site()->whereIn('slug', [SitePages::HOME, ...array_keys(SitePages::SECTIONS)])->get()->keyBy('slug');
        $home = $pages->get(SitePages::HOME);

        return Inertia::render('Welcome', [
            'intro' => $home?->summary,
            'cover' => $home !== null ? $renderer->render($home->content)['cover'] : null,
            'sections' => collect(SitePages::SECTIONS)->map(fn (string $title, string $slug) => [
                'slug' => $slug,
                'title' => $pages->get($slug)->title ?? $title,
                'text' => $pages->get($slug)?->summary,
                'url' => SitePages::url($slug),
            ])->values()->all(),
            'currentEvents' => $feed->currentEvents($user),
            'latestThreads' => $feed->latestThreads($user),
            'latestWiki' => $feed->latestWiki(),
            'inChat' => $feed->inChat($user),
            'editUrl' => $access->editsSitePages($user) && $home !== null ? '/pages/home/edit' : null,
        ]);
    }
}
