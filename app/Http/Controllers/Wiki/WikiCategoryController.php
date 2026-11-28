<?php

namespace App\Http\Controllers\Wiki;

use App\Http\Controllers\Controller;
use App\Models\WikiCategory;
use App\Wiki\Unsplash;
use App\Wiki\WikiAccess;
use App\Wiki\WikiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Wiki editors' tools: the category list (add, rename, move, remove) and
 * the image picker's Unsplash search.
 */
class WikiCategoryController extends Controller
{
    public function __construct(private WikiAccess $access) {}

    public function index(Request $request, WikiPresenter $presenter): Response
    {
        $this->authorizeEditor($request);

        return Inertia::render('wiki/Categories', [
            'categories' => $presenter->tree(),
            'flat' => $presenter->flatCategories(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $this->authorizeEditor($request);
        $data = $this->validated($request);

        $category = WikiCategory::query()->create([
            'name' => $data['name'],
            'slug' => $this->freeSlug($data['name']),
            'parent_id' => $data['parent_id'] ?? null,
            'description' => $data['description'] ?? null,
            'position' => (int) WikiCategory::query()->where('parent_id', $data['parent_id'] ?? null)->max('position') + 1,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['id' => $category->id, 'name' => $category->name, 'parentId' => $category->parent_id], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Category “{$category->name}” added."]);

        return back();
    }

    public function update(Request $request, WikiCategory $category): RedirectResponse
    {
        $this->authorizeEditor($request);
        $data = $this->validated($request, $category);

        // A category can't sit inside itself or one of its own.
        $parent = isset($data['parent_id']) ? WikiCategory::query()->find((int) $data['parent_id']) : null;

        for ($walk = $parent; $walk !== null; $walk = $walk->parent) {
            if ($walk->id === $category->id) {
                return back()->withErrors(['parent_id' => 'A category can’t go inside itself.']);
            }
        }

        $category->forceFill([
            'name' => $data['name'],
            'parent_id' => $parent?->id,
            'description' => $data['description'] ?? null,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Category saved.']);

        return back();
    }

    public function destroy(Request $request, WikiCategory $category): RedirectResponse
    {
        $this->authorizeEditor($request);

        // Its sub-categories move up; its pages simply leave it.
        WikiCategory::query()->where('parent_id', $category->id)->update(['parent_id' => $category->parent_id]);
        $category->delete();

        Inertia::flash('toast', ['type' => 'info', 'message' => "Category “{$category->name}” removed. Its pages are still there."]);

        return back();
    }

    public function unsplash(Request $request, Unsplash $unsplash): JsonResponse
    {
        $this->authorizeImagePicker($request, $unsplash);
        $data = $request->validate(['q' => ['required', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        return response()->json($unsplash->search($data['q'], (int) ($data['page'] ?? 1)));
    }

    public function unsplashUsed(Request $request, Unsplash $unsplash): JsonResponse
    {
        $this->authorizeImagePicker($request, $unsplash);
        $data = $request->validate(['download' => ['required', 'string', 'max:500']]);

        return response()->json(['ok' => $unsplash->track($data['download'])]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?WikiCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('wiki_categories', 'name')->where('parent_id', $request->input('parent_id'))->ignore($category?->id)],
            'parent_id' => ['nullable', 'integer', 'exists:wiki_categories,id'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
    }

    private function freeSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';

        for ($slug = $base, $n = 2; WikiCategory::query()->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    private function authorizeEditor(Request $request): void
    {
        abort_unless($this->access->editsWiki($request->user()), 403);
    }

    /**
     * Anyone who edits a block-editor page: Wiki editors, and players on their bios.
     */
    private function authorizeImagePicker(Request $request, Unsplash $unsplash): void
    {
        abort_unless($unsplash->enabled() && $request->user()?->isApproved(), 404);
    }
}
