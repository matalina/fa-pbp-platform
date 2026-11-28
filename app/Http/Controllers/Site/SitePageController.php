<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use App\Site\Credits;
use App\Site\SitePages;
use App\Site\SitePresenter;
use App\Wiki\WikiAccess;
use App\Wiki\WikiPresenter;
use App\Wiki\WikiRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reading the main site's pages: /rules, /get-started and every other
 * site page at the top level, a section page with the pages filed under
 * it, and each page's history. All public and indexable; drafts are
 * seen by Site editors only.
 */
/**
 * @see LegacyRedirectController for old addresses that moved.
 */
class SitePageController extends Controller
{
    public function __construct(private SitePresenter $presenter, private WikiAccess $access) {}

    /**
     * The site's fallback route: an address nothing else answers is
     * looked up as a site page before it's a 404.
     */
    public function fallback(Request $request, Credits $credits): Response|RedirectResponse
    {
        $slug = trim($request->path(), '/');
        abort_unless(preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/i', $slug) === 1, 404);

        return $this->show($request, $credits, $slug);
    }

    public function show(Request $request, Credits $credits, string $slug): Response|RedirectResponse
    {
        if ($slug === SitePages::HOME) {
            return redirect('/', 301);
        }

        $page = WikiPage::query()->site()->where('slug', mb_strtolower($slug))->first();
        $editor = $this->access->editsSitePages($request->user());

        // An old main-site address whose page moved (or became a wiki page).
        if ($page === null && ($to = LegacyRedirectController::forOldPage($slug)) !== null && $to !== '/'.mb_strtolower($slug)) {
            return redirect($to, 301);
        }

        abort_if($page === null || ($page->is_draft && ! $editor), 404);

        if ($slug !== $page->slug) {
            return redirect($page->url(), 301);
        }

        $isSection = SitePages::isSection((string) $page->slug);

        return Inertia::render('site/Show', [
            'page' => $this->presenter->page($page),
            'isSection' => $isSection,
            'sectionPages' => $isSection ? $this->presenter->sectionPages((string) $page->slug, $editor) : [],
            'software' => $page->slug === 'credits' ? $credits->software() : null,
            'canEdit' => $editor,
        ]);
    }

    public function history(Request $request, WikiPresenter $wiki, string $slug): Response
    {
        $page = $this->find($request, $slug);

        return Inertia::render('wiki/History', [
            'page' => ['title' => $page->title, 'url' => $page->url(), 'historyUrl' => "/pages/{$page->slug}/history"],
            'revisions' => $page->revisions()->with('user')->limit(200)->get()
                ->map(fn (WikiRevision $r) => $wiki->revision($r))->all(),
            'canRestore' => $this->access->editsSitePages($request->user()),
        ]);
    }

    public function revision(Request $request, WikiPresenter $wiki, WikiRenderer $renderer, string $slug, int $revision): Response
    {
        $page = $this->find($request, $slug);
        $model = $page->revisions()->with('user')->whereKey($revision)->firstOrFail();
        $history = "/pages/{$page->slug}/history";

        return Inertia::render('wiki/Revision', [
            'page' => ['title' => $page->title, 'url' => $page->url(), 'historyUrl' => $history, 'restoreUrl' => "{$history}/{$model->id}/restore"],
            'revision' => [...$wiki->revision($model), 'html' => $renderer->render($model->content, extract: false)['html'], 'isCurrent' => $page->revisions()->value('id') === $model->id],
            'canRestore' => $this->access->editsSitePages($request->user()),
        ]);
    }

    private function find(Request $request, string $slug): WikiPage
    {
        $page = WikiPage::query()->site()->where('slug', mb_strtolower($slug))->firstOrFail();
        abort_if($page->is_draft && ! $this->access->editsSitePages($request->user()), 404);

        return $page;
    }
}
