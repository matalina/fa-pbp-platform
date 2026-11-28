<?php

namespace App\Http\Controllers\Forums;

use App\Forums\Storylines;
use App\Http\Controllers\Controller;
use App\Models\Thread;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Linked threads and the Complete / Closed tags, set by the thread's
 * starter or the forum's moderators.
 */
class StorylineController extends Controller
{
    // Resolved per request: ForumAccess keeps the forum list for its own lifetime.
    private function storylines(): Storylines
    {
        return app(Storylines::class);
    }

    public function tags(Request $request, int $thread): RedirectResponse
    {
        $model = $this->editable($request, $thread);
        $data = $request->validate(['complete' => ['required', 'boolean'], 'closed' => ['required', 'boolean']]);

        $model->forceFill(['is_complete' => (bool) $data['complete'], 'is_scene_closed' => (bool) $data['closed']])->save();

        return back();
    }

    public function link(Request $request, int $thread): RedirectResponse
    {
        $model = $this->editable($request, $thread);
        $data = $request->validate([
            'thread' => ['required', 'integer'],
            'direction' => ['required', 'in:follows,precedes'],
        ]);

        $other = Thread::query()->whereKey((int) $data['thread'])->first();

        if ($other === null) {
            throw ValidationException::withMessages(['thread' => 'That thread wasn’t found.']);
        }

        $this->storylines()->link($request->user(), $model, $other, $data['direction']);

        return back();
    }

    public function unlink(Request $request, int $link): RedirectResponse
    {
        $this->storylines()->unlink($request->user(), $link);

        return back();
    }

    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:200']]);

        return response()->json(['results' => $this->storylines()->lookup($request->user(), $data['q'])]);
    }

    private function editable(Request $request, int $thread): Thread
    {
        $model = Thread::query()->findOrFail($thread);
        abort_unless($this->storylines()->canEdit($request->user(), $model), 403);

        return $model;
    }
}
