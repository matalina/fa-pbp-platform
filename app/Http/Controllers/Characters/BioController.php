<?php

namespace App\Http\Controllers\Characters;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Wiki\WikiEditController;
use App\Models\Character;
use App\Models\Draft;
use App\Models\WikiPage;
use App\Models\WikiRevision;
use App\Wiki\PageWriter;
use App\Wiki\Templates;
use App\Wiki\WikiAccess;
use App\Wiki\WikiPresenter;
use App\Wiki\WikiRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A character's bio page: free-form, in the same block editor as the
 * wiki (columns included, no HTML block), edited by its owner and by
 * staff. Every save is kept; the history is public like the wiki's.
 */
class BioController extends Controller
{
    public function __construct(private WikiAccess $access, private WikiPresenter $presenter) {}

    public function edit(Request $request, Character $character): Response
    {
        abort_unless($this->access->editsBio($request->user(), $character), 403);
        $page = $this->page($character);
        $key = "bio:{$character->id}";

        return Inertia::render('characters/EditBio', [
            'character' => ['id' => $character->id, 'name' => $character->name, 'url' => $character->url()],
            'content' => $page?->content ?: Templates::bio(),
            'isNew' => $page === null,
            'draftKey' => $key,
            'draft' => Draft::forPage($request->user(), $key),
            'editor' => $this->presenter->editor($request->user(), true),
        ]);
    }

    public function update(Request $request, PageWriter $writer, Character $character): RedirectResponse
    {
        abort_unless($this->access->editsBio($request->user(), $character), 403);

        $data = $request->validate([
            'content' => ['present', 'nullable', 'string', 'max:'.WikiEditController::MAX_CONTENT],
            'note' => ['nullable', 'string', 'max:250'],
        ]);

        $writer->saveBio($character, (string) ($data['content'] ?? ''), $request->user(), $data['note'] ?? null);
        Draft::forget($request->user(), "bio:{$character->id}");

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bio saved.']);

        return redirect($character->url());
    }

    public function history(Character $character): Response
    {
        abort_unless($character->isPublic() || $this->access->editsBio(request()->user(), $character), 404);
        $page = $this->page($character);

        return Inertia::render('wiki/History', [
            'page' => ['title' => "{$character->name}’s bio", 'url' => $character->url(), 'historyUrl' => "/characters/{$character->id}/bio/history"],
            'revisions' => $page ? $page->revisions()->with('user')->limit(200)->get()->map(fn (WikiRevision $r) => $this->presenter->revision($r))->all() : [],
            'canRestore' => $this->access->editsBio(request()->user(), $character),
        ]);
    }

    public function revision(WikiRenderer $renderer, Character $character, int $revision): Response
    {
        abort_unless($character->isPublic() || $this->access->editsBio(request()->user(), $character), 404);
        $page = $this->page($character);
        abort_if($page === null, 404);
        $model = $page->revisions()->with('user')->whereKey($revision)->firstOrFail();

        return Inertia::render('wiki/Revision', [
            'page' => ['title' => "{$character->name}’s bio", 'url' => $character->url(), 'historyUrl' => "/characters/{$character->id}/bio/history", 'restoreUrl' => "/characters/{$character->id}/bio/history/{$model->id}/restore"],
            'revision' => [...$this->presenter->revision($model), 'html' => $renderer->render($model->content, extract: false)['html'], 'isCurrent' => $page->revisions()->value('id') === $model->id],
            'canRestore' => $this->access->editsBio(request()->user(), $character),
        ]);
    }

    public function restore(Request $request, PageWriter $writer, Character $character, int $revision): RedirectResponse
    {
        abort_unless($this->access->editsBio($request->user(), $character), 403);
        $page = $this->page($character);
        abort_if($page === null, 404);

        $writer->restore($page, $page->revisions()->whereKey($revision)->firstOrFail(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Earlier version restored.']);

        return redirect($character->url());
    }

    private function page(Character $character): ?WikiPage
    {
        return $character->bio_page_id ? WikiPage::query()->find($character->bio_page_id) : null;
    }
}
