<?php

namespace App\Http\Controllers\Site;

use App\Characters\CharacterClaim;
use App\Http\Controllers\Controller;
use App\Import\MyBB\LinkRewriter;
use App\Import\Site\SiteImporter;
use App\Models\WikiPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Old addresses keep working: each redirects for good (301) to its new
 * page, or is a plain 404 when nothing matches.
 *
 * - The MyBB forum: thread-1300.html, showthread.php?tid=…, member.php?uid=…
 *   and the rest, under /forums (where forums.thefirstage.org points once
 *   the site moves to the main domain), mapped as the import maps links.
 * - The story app: /the-story/forward, /the-story/{name}/reverse, also
 *   under the old /pages prefix.
 * - Old WordPress pages: thefirstage.org/{slug}/ for pages that moved.
 * - Mythos posts: /mythos/{slug} to their wiki page.
 */
class LegacyRedirectController extends Controller
{
    public function forum(Request $request, string $file): RedirectResponse
    {
        $query = $request->getQueryString();
        $url = 'https://forums.thefirstage.org/'.$file.($query ? '?'.$query : '');
        $to = (new LinkRewriter(['forums.thefirstage.org']))->map($url);

        abort_if($to === null || ! str_starts_with($to, '/'), 404);

        return redirect($to, 301);
    }

    public function story(?string $first = null, ?string $second = null): RedirectResponse
    {
        // /the-story/{dir} or /the-story/{name}/{dir}.
        [$name, $dir] = $second === null ? [null, $first] : [$first, $second];
        $order = $dir === 'reverse' ? '&order=reverse' : '';

        if ($name === null) {
            return redirect('/story'.($order ? '?'.ltrim($order, '&') : ''), 301);
        }

        $character = app(CharacterClaim::class)->find(str_replace('-', ' ', rawurldecode($name)));
        abort_if($character === null, 404);

        return redirect($character->url().'?tab=story'.$order, 301);
    }

    public function mythos(string $slug): RedirectResponse
    {
        return redirect('/wiki/'.mb_strtolower($slug), 301);
    }

    /**
     * Where an old WordPress page address goes now, or null. Pages that
     * kept their address (/rules, /about) are served as they are.
     */
    public static function forOldPage(string $slug): ?string
    {
        $slug = mb_strtolower($slug);

        if (isset(SiteImporter::REPLACED[$slug])) {
            return SiteImporter::REPLACED[$slug];
        }

        $plan = SiteImporter::PLAN[$slug] ?? null;

        if ($plan !== null) {
            return match ($plan['to']) {
                'site' => '/'.$plan['slug'],
                'wiki' => '/wiki/'.$plan['slug'],
                // Folded into an existing wiki page.
                default => isset($plan['slug']) ? '/wiki/'.$plan['slug']
                    : (WikiPage::query()->wiki()->where('title', (string) data_get($plan, 'title', ''))->first()?->url() ?? '/wiki'),
            };
        }

        // A wiki page (or an old name of one) at the top level.
        return WikiPage::query()->wiki()->where('slug', $slug)->exists() ? "/wiki/{$slug}" : null;
    }
}
