<?php

namespace App\Http\Controllers\Wiki;

use App\Comments\Comments;
use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\Comment;
use App\Models\WikiCategory;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use App\Wiki\Templates;
use App\Wiki\WikiAccess;
use App\Wiki\WikiPresenter;
use App\Wiki\WikiRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reading the wiki: the front page, every page A to Z, categories, each
 * page, and its history. Everything here is public and indexable; drafts
 * are seen by Wiki editors only.
 */
class WikiPageController extends Controller
{
    public function __construct(private WikiPresenter $presenter, private WikiAccess $access) {}

    public function index(Request $request): Response
    {
        $editor = $this->access->editsWiki($request->user());

        return Inertia::render('wiki/Index', [
            'categories' => $this->presenter->tree(),
            'recent' => WikiPage::query()->published()->latest('updated_at')->limit(12)->get()
                ->map(fn (WikiPage $p) => $this->presenter->row($p))->all(),
            'total' => WikiPage::query()->published()->count(),
            'canEdit' => $editor,
            'templates' => $editor ? collect(Templates::wiki())->map(fn (array $t, string $key) => ['key' => $key, 'label' => $t['label'], 'description' => $t['description']])->values()->all() : [],
            'drafts' => $editor ? WikiPage::query()->wiki()->where('is_draft', true)->orderBy('title')->get()->map(fn (WikiPage $p) => $this->presenter->row($p))->all() : [],
        ]);
    }

    public function all(Request $request): Response
    {
        $pages = WikiPage::query()->published()->orderBy('title')->get(['id', 'title', 'slug', 'is_past_life']);

        return Inertia::render('wiki/All', [
            'pages' => $pages->map(fn (WikiPage $p) => ['title' => $p->title, 'url' => $p->url(), 'isPastLife' => $p->is_past_life])->all(),
        ]);
    }

    public function category(string $slug): Response|RedirectResponse
    {
        $category = WikiCategory::query()->where('slug', $slug)->first();
        abort_if($category === null, 404);

        $pages = $category->pages()->published()->orderBy('title')->get();

        return Inertia::render('wiki/Category', [
            'category' => [
                'name' => $category->name,
                'description' => $category->description,
                'url' => $category->url(),
            ],
            'crumbs' => $this->presenter->crumbs($category->parent),
            'children' => $category->children()->get()->map(fn (WikiCategory $c) => [
                'name' => $c->name,
                'url' => $c->url(),
                'pages' => $c->pages()->published()->count(),
            ])->all(),
            'pages' => $pages->map(fn (WikiPage $p) => $this->presenter->row($p))->all(),
        ]);
    }

    public function show(Request $request, string $slug): Response|RedirectResponse
    {
        $page = WikiPage::query()->wiki()->where('slug', mb_strtolower($slug))->first();

        if ($page === null) {
            return $this->redirectFor($slug) ?? abort(404);
        }

        $editor = $this->access->editsWiki($request->user());
        abort_if($page->is_draft && ! $editor, 404);

        if ($slug !== $page->slug) {
            return redirect($page->url(), 301);
        }

        return Inertia::render('wiki/Show', [
            'page' => $this->presenter->page($page),
            'related' => $this->presenter->related($page),
            'comments' => fn () => app(Comments::class)->forPage(Comment::WIKI_PAGE, $page->id, $request->user()),
            'canEdit' => $editor,
        ]);
    }

    public function history(string $slug): Response
    {
        $page = $this->find($slug);

        return Inertia::render('wiki/History', [
            'page' => ['title' => $page->title, 'url' => $page->url(), 'historyUrl' => $page->url().'/history'],
            'revisions' => $page->revisions()->with('user')->limit(200)->get()
                ->map(fn (WikiRevision $r) => $this->presenter->revision($r))->all(),
            'canRestore' => $this->access->editsWiki(request()->user()),
        ]);
    }

    public function revision(WikiRenderer $renderer, string $slug, int $revision): Response
    {
        $page = $this->find($slug);
        $model = $page->revisions()->with('user')->whereKey($revision)->firstOrFail();
        $rendered = $renderer->render($model->content, extract: false);

        return Inertia::render('wiki/Revision', [
            'page' => ['title' => $page->title, 'url' => $page->url(), 'historyUrl' => $page->url().'/history', 'restoreUrl' => $page->url()."/history/{$model->id}/restore"],
            'revision' => [...$this->presenter->revision($model), 'html' => $rendered['html'], 'isCurrent' => $page->revisions()->value('id') === $model->id],
            'canRestore' => $this->access->editsWiki(request()->user()),
        ]);
    }

    private function find(string $slug): WikiPage
    {
        $page = WikiPage::query()->wiki()->where('slug', mb_strtolower($slug))->firstOrFail();
        abort_if($page->is_draft && ! $this->access->editsWiki(request()->user()), 404);

        return $page;
    }

    /**
     * Old addresses: a renamed page, or a character's wiki page that is
     * now part of its profile.
     */
    private function redirectFor(string $slug): ?RedirectResponse
    {
        $redirect = DB::table('wiki_redirects')->where('slug', mb_strtolower($slug))->first();

        if ($redirect === null) {
            return null;
        }

        if ($redirect->character_id !== null) {
            $character = Character::query()->publicProfiles()->find((int) $redirect->character_id);

            return $character ? redirect($character->url(), 301) : null;
        }

        $page = WikiPage::query()->published()->find((int) $redirect->wiki_page_id);

        return $page ? redirect($page->url(), 301) : null;
    }

    /**
     * Pages and characters for the editor's link picker.
     */
    public function suggest(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $like = '%'.addcslashes($q, '%_\\').'%';
        $pages = WikiPage::query()->published()->where('title', 'like', $like)->orderByRaw('title like ? desc', [addcslashes($q, '%_\\').'%'])->orderBy('title')->limit(8)->get(['title', 'slug'])
            ->map(fn (WikiPage $p) => ['label' => $p->title, 'url' => $p->url(), 'kind' => 'Wiki page']);
        $characters = Character::query()->publicProfiles()
            ->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('alias_name', 'like', $like))
            ->orderBy('name')->limit(6)->get(['id', 'first_name', 'last_name', 'name'])
            ->map(fn (Character $c) => ['label' => $c->name, 'url' => $c->url(), 'kind' => 'Character']);

        $sitePages = WikiPage::query()->site()->where('is_draft', false)->where('slug', '!=', 'home')->where('title', 'like', $like)->orderBy('title')->limit(4)->get(['kind', 'title', 'slug'])
            ->map(fn (WikiPage $p) => ['label' => $p->title, 'url' => $p->url(), 'kind' => 'Site page']);

        return response()->json([...$pages->all(), ...$characters->all(), ...$sitePages->all()]);
    }
}
