<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Wiki\WikiEditController;
use App\Models\Draft;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use App\Site\SitePages;
use App\Site\SitePresenter;
use App\Wiki\PageWriter;
use App\Wiki\WikiAccess;
use App\Wiki\WikiPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Writing the main site's pages, with the same block editor as the
 * wiki: Site editors (staff or not) and admins. The pages that always
 * exist keep their addresses; others can be added, renamed and filed
 * under one of the home page's sections.
 */
class SitePageEditController extends Controller
{
    public function __construct(private WikiAccess $access, private PageWriter $writer) {}

    public function index(Request $request, SitePresenter $presenter): Response
    {
        $this->authorizeEditor($request);

        return Inertia::render('site/Index', [
            'pages' => $presenter->all(),
        ]);
    }

    public function create(Request $request, WikiPresenter $wiki): Response
    {
        $this->authorizeEditor($request);
        $section = (string) $request->query('section');

        return $this->form($request, $wiki, new WikiPage([
            'kind' => WikiPage::SITE,
            'title' => '',
            'section' => SitePages::isSection($section) ? $section : null,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeEditor($request);
        $page = new WikiPage(['kind' => WikiPage::SITE]);
        $data = $this->validated($request, $page);

        $this->writer->save($page, $data, $request->user(), ['allow_html' => $this->access->usesHtmlBlock($request->user()), 'note' => $data['note'] ?? null]);
        Draft::forget($request->user(), 'page:0');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page created.']);

        return redirect($page->url());
    }

    public function edit(Request $request, WikiPresenter $wiki, string $slug): Response
    {
        $this->authorizeEditor($request);

        return $this->form($request, $wiki, $this->find($slug));
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $this->authorizeEditor($request);
        $page = $this->find($slug);
        $data = $this->validated($request, $page);

        $this->writer->save($page, $data, $request->user(), ['allow_html' => $this->access->usesHtmlBlock($request->user()), 'note' => $data['note'] ?? null]);
        Draft::forget($request->user(), "page:{$page->id}");
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page saved.']);

        return redirect($page->url());
    }

    public function restore(Request $request, string $slug, int $revision): RedirectResponse
    {
        $this->authorizeEditor($request);
        $page = $this->find($slug);
        $model = WikiRevision::query()->where('wiki_page_id', $page->id)->findOrFail($revision);

        $this->writer->restore($page, $model, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Earlier version restored.']);

        return redirect($page->url());
    }

    private function form(Request $request, WikiPresenter $wiki, WikiPage $page): Response
    {
        $draftKey = 'page:'.($page->exists ? $page->id : 0);
        $system = $page->exists && SitePages::isSystem((string) $page->slug);

        return Inertia::render('site/Edit', [
            'page' => [
                'id' => $page->exists ? $page->id : null,
                'url' => $page->exists ? $page->url() : null,
                'title' => $page->title,
                'slug' => $page->slug,
                'content' => $page->content,
                'summary' => $page->summary,
                'section' => $page->section,
                'position' => $page->position,
                'isDraft' => $page->is_draft,
                // The pages that always exist keep their address and can't be hidden.
                'isSystem' => $system,
                'isSection' => $system && SitePages::isSection((string) $page->slug),
                'isHome' => $page->slug === SitePages::HOME,
            ],
            'sections' => self::sections(),
            'draftKey' => $draftKey,
            'draft' => Draft::forPage($request->user(), $draftKey),
            'editor' => $wiki->editor($request->user(), false),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, WikiPage $page): array
    {
        $system = $page->exists && SitePages::isSystem((string) $page->slug);

        if ($system) {
            $request->merge(['slug' => $page->slug, 'is_draft' => false]);
        } elseif (trim((string) $request->input('slug')) === '' && trim((string) $request->input('title')) !== '') {
            $request->merge(['slug' => $page->slug ?? self::freeSlug((string) $request->input('title'))]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:180', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(SitePages::reserved()),
                Rule::unique('wiki_pages', 'slug')->where('kind', WikiPage::SITE)->ignore($page->id)],
            'content' => ['present', 'nullable', 'string', 'max:'.WikiEditController::MAX_CONTENT],
            'summary' => ['nullable', 'string', 'max:300'],
            'section' => ['nullable', 'string', Rule::in(array_keys(SitePages::SECTIONS))],
            'position' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_draft' => ['boolean'],
            'note' => ['nullable', 'string', 'max:250'],
        ], [
            'slug.regex' => 'Use lower-case letters, numbers and dashes.',
            'slug.unique' => 'Another page already has that address.',
            'slug.not_in' => 'That address is taken by another part of the site.',
        ], ['slug' => 'address']);

        $data['content'] = (string) ($data['content'] ?? '');
        $data['is_draft'] = (bool) ($data['is_draft'] ?? false);
        $data['position'] = (int) ($data['position'] ?? 0);
        $data['section'] ??= null;

        // A section page isn't filed under another section.
        if ($system && (SitePages::isSection((string) $page->slug) || $page->slug === SitePages::HOME)) {
            $data['section'] = null;
        }

        return $data;
    }

    private static function freeSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'page';
        $reserved = SitePages::reserved();

        for ($slug = $base, $n = 2; in_array($slug, $reserved, true) || WikiPage::query()->site()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private static function sections(): array
    {
        return collect(SitePages::SECTIONS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all();
    }

    private function find(string $slug): WikiPage
    {
        return WikiPage::query()->site()->where('slug', mb_strtolower($slug))->firstOrFail();
    }

    private function authorizeEditor(Request $request): void
    {
        abort_unless($this->access->editsSitePages($request->user()), 403);
    }
}
