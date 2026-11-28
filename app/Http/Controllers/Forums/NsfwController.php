<?php

namespace App\Http\Controllers\Forums;

use App\Forums\ForumAccess;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\Thread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The NSFW tick boxes: the author or a moderator can toggle a thread's
 * or a post's flag at any time.
 */
class NsfwController extends Controller
{
    public function __construct(private ForumAccess $access) {}

    public function thread(Request $request, int $thread): RedirectResponse
    {
        $model = Thread::query()->findOrFail($thread);
        $this->authorise($request, $model, $model->user_id);

        $model->forceFill(['is_nsfw' => $request->boolean('nsfw')])->save();

        return back();
    }

    public function post(Request $request, int $post): RedirectResponse
    {
        $model = Post::query()->visible()->with('thread')->findOrFail($post);
        $this->authorise($request, $model->thread, $model->user_id);

        $model->forceFill(['is_nsfw' => $request->boolean('nsfw')])->save();

        return back();
    }

    private function authorise(Request $request, Thread $thread, ?int $authorId): void
    {
        $user = $request->user();
        $forum = $this->access->find($thread->forum_id);

        abort_if($forum === null || ! $this->access->canView($user, $forum), 404);
        abort_unless($user->isApproved() && ($authorId === $user->id || $this->access->moderatesForum($user, $forum)), 403);
        $request->validate(['nsfw' => ['required', 'boolean']]);
    }
}
