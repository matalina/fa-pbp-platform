<?php

namespace App\Http\Controllers\Wiki;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\Draft;
use App\Models\Upload;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use App\Wiki\PageWriter;
use App\Wiki\Templates;
use App\Wiki\WikiAccess;
use App\Wiki\WikiPresenter;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Writing the wiki: new pages (blank or from a template), editing, and
 * bringing back an earlier version. Wiki editors and admins only.
 */
class WikiEditController extends Controller
{
    public const MAX_CONTENT = 1_000_000;

    public function __construct(private WikiPresenter $presenter, private WikiAccess $access, private PageWriter $writer) {}

    public function create(Request $request): Response
    {
        $this->authorizeEditor($request);
        $templates = Templates::wiki();
        $key = array_key_exists((string) $request->query('template'), $templates) ? (string) $request->query('template') : 'blank';

        return $this->form($request, new WikiPage([
            'title' => '',
            'content' => $templates[$key]['html'],
            'template' => $key === 'blank' ? null : $key,
            'is_past_life' => (bool) ($templates[$key]['pastLife'] ?? false),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeEditor($request);
        $page = new WikiPage(['kind' => WikiPage::WIKI]);
        $data = $this->validated($request, $page);

        $this->writer->save($page, $data, $request->user(), ['allow_html' => $this->access->usesHtmlBlock($request->user()), 'note' => $data['note'] ?? null]);
        Draft::forget($request->user(), 'wiki:0');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page created.']);

        return redirect($page->url());
    }

    public function edit(Request $request, string $slug): Response
    {
        $this->authorizeEditor($request);

        return $this->form($request, $this->find($slug));
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $this->authorizeEditor($request);
        $page = $this->find($slug);
        $data = $this->validated($request, $page);

        $this->writer->save($page, $data, $request->user(), ['allow_html' => $this->access->usesHtmlBlock($request->user()), 'note' => $data['note'] ?? null]);
        Draft::forget($request->user(), "wiki:{$page->id}");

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

    private function form(Request $request, WikiPage $page): Response
    {
        $page->loadMissing(['categories', 'pastLifeOf']);
        $draftKey = 'wiki:'.($page->exists ? $page->id : 0);

        return Inertia::render('wiki/Edit', [
            'page' => [
                'id' => $page->exists ? $page->id : null,
                'url' => $page->exists ? $page->url() : null,
                'title' => $page->title,
                'slug' => $page->slug,
                'content' => $page->content,
                'summary' => $page->summary,
                'categories' => $page->categories->pluck('id')->all(),
                'isPastLife' => $page->is_past_life,
                'pastLifeOf' => $page->pastLifeOf ? ['id' => $page->pastLifeOf->id, 'name' => $page->pastLifeOf->name] : null,
                'pastLifeAvatar' => $page->past_life_avatar,
                'isDraft' => $page->is_draft,
                'template' => $page->template,
            ],
            'categories' => $this->presenter->flatCategories(),
            'draftKey' => $draftKey,
            'draft' => Draft::forPage($request->user(), $draftKey),
            'editor' => $this->presenter->editor($request->user(), false),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, WikiPage $page): array
    {
        if (trim((string) $request->input('slug')) === '' && trim((string) $request->input('title')) !== '') {
            $request->merge(['slug' => $page->slug ?? self::freeSlug((string) $request->input('title'))]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:180', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(['new', 'all', 'category', 'categories', 'links', 'unsplash']),
                Rule::unique('wiki_pages', 'slug')->where('kind', WikiPage::WIKI)->ignore($page->id)],
            'content' => ['present', 'nullable', 'string', 'max:'.self::MAX_CONTENT],
            'summary' => ['nullable', 'string', 'max:300'],
            'categories' => ['array', 'max:20'],
            'categories.*' => ['integer', 'exists:wiki_categories,id'],
            'is_past_life' => ['boolean'],
            'past_life_of_id' => ['nullable', 'integer', Rule::exists('characters', 'id')->where('is_shared', false)],
            'past_life_avatar' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail) use ($page) {
                if ($value === null || $value === $page->past_life_avatar) {
                    return;
                }

                $path = is_string($value) && str_starts_with($value, '/storage/') ? substr($value, 9) : null;

                if ($path === null || ! Upload::query()->where('path', $path)->where('mime', 'like', 'image/%')->exists()) {
                    $fail('Choose an image from the uploads library.');
                }
            }],
            'is_draft' => ['boolean'],
            'note' => ['nullable', 'string', 'max:250'],
        ], [
            'slug.regex' => 'Use lower-case letters, numbers and dashes.',
            'slug.unique' => 'Another page already has that address.',
        ], ['slug' => 'address']);

        $data['content'] = (string) ($data['content'] ?? '');
        $data['categories'] = $data['categories'] ?? [];
        $data['is_past_life'] = (bool) ($data['is_past_life'] ?? false);
        $data['is_draft'] = (bool) ($data['is_draft'] ?? false);

        if (! $data['is_past_life']) {
            $data['past_life_of_id'] = null;
        } elseif (isset($data['past_life_of_id']) && ! Character::query()->publicProfiles()->whereKey($data['past_life_of_id'])->exists()) {
            $data['past_life_of_id'] = null;
        }

        return $data;
    }

    public static function freeSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'page';

        for ($slug = $base, $n = 2; WikiPage::query()->wiki()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private function find(string $slug): WikiPage
    {
        return WikiPage::query()->wiki()->where('slug', mb_strtolower($slug))->firstOrFail();
    }

    private function authorizeEditor(Request $request): void
    {
        abort_unless($this->access->editsWiki($request->user()), 403);
    }
}
