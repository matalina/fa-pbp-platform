<?php

namespace App\Http\Controllers\Forums;

use App\Forums\ForumAccess;
use App\Forums\PostingIdentity;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Forums\PostingController as Posting;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Moderation\Moderator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Moderator tools on posts and threads. Staff and groups with the
 * moderate-forums permission moderate everywhere; other groups moderate
 * the forums they were given (and the forums below them).
 */
class ModerationController extends Controller
{
    public function __construct(private ForumAccess $access, private Moderator $moderator) {}

    public function editPost(Request $request, int $post): RedirectResponse
    {
        [$model] = $this->post($request, $post);
        $isFirst = $model->thread->first_post_id === $model->id;
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.Posting::MAX_MESSAGE],
            'subject' => [$isFirst ? 'required' : 'prohibited', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:500'],
        ], ['reason.required' => 'Give a reason: it’s shown under the post.']);

        $this->moderator->editPost($request->user(), $model, $data['message'], isset($data['subject']) ? trim($data['subject']) : null, $data['reason']);

        return back();
    }

    public function hidePost(Request $request, int $post): RedirectResponse
    {
        [$model] = $this->post($request, $post);
        $this->moderator->hidePost($request->user(), $model, $this->reason($request));

        return back();
    }

    public function restorePost(Request $request, int $post): RedirectResponse
    {
        [$model] = $this->post($request, $post);
        $this->moderator->restorePost($request->user(), $model);

        return back();
    }

    public function deletePost(Request $request, int $post): RedirectResponse
    {
        [$model] = $this->post($request, $post);
        $thread = $model->thread;
        $this->moderator->deletePost($request->user(), $model, $this->reason($request));
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Post deleted for good.']);

        return redirect($thread->url());
    }

    /**
     * Shows a post as any character, or as an account (the author's own,
     * unless another is named).
     */
    public function postIdentity(Request $request, int $post): RedirectResponse
    {
        [$model] = $this->post($request, $post);
        $data = $request->validate([
            'identity' => ['required', 'string', 'max:40'],
            'account' => ['nullable', 'string', 'max:60'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $character = null;
        $account = null;

        if ($data['identity'] === PostingIdentity::ACCOUNT) {
            $account = filled($data['account'] ?? null) ? User::findByName((string) $data['account']) : $model->user;

            if ($account === null || $account->isDeletedMember()) {
                return back()->withErrors(['account' => 'No account by that name.']);
            }
        } else {
            $id = (int) preg_replace('/^character:/', '', $data['identity']);
            $character = Character::find($id);

            if ($character === null) {
                return back()->withErrors(['identity' => 'No character with that id.']);
            }
        }

        $this->moderator->changePostIdentity($request->user(), $model, $character, $account, $data['reason'] ?? null);

        return back();
    }

    public function lock(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->thread($request, $thread);
        $data = $request->validate(['closed' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:500']]);
        $this->moderator->lock($request->user(), $model, $data['closed'], $data['reason'] ?? null);

        return back();
    }

    public function pin(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->thread($request, $thread);
        $data = $request->validate(['sticky' => ['required', 'boolean']]);
        $this->moderator->pin($request->user(), $model, $data['sticky']);

        return back();
    }

    public function rename(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->thread($request, $thread);
        $data = $request->validate(['subject' => ['required', 'string', 'max:120'], 'reason' => ['nullable', 'string', 'max:500']]);
        $this->moderator->rename($request->user(), $model, trim($data['subject']), $data['reason'] ?? null);

        return redirect($model->refresh()->url());
    }

    public function move(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->thread($request, $thread);
        $data = $request->validate(['forum_id' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:500']]);
        $to = $this->destination($request, (int) $data['forum_id']);
        $this->moderator->move($request->user(), $model, $to, $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Moved to {$to->name}."]);

        return back();
    }

    public function hideThread(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->thread($request, $thread);
        $this->moderator->hideThread($request->user(), $model, $this->reason($request));

        return back();
    }

    public function restoreThread(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->thread($request, $thread);
        $this->moderator->restoreThread($request->user(), $model);

        return back();
    }

    public function deleteThread(Request $request, int $thread): RedirectResponse
    {
        [$model, $forum] = $this->thread($request, $thread);
        $this->moderator->deleteThread($request->user(), $model, $this->reason($request));
        Inertia::flash('toast', ['type' => 'info', 'message' => 'Thread deleted for good.']);

        return redirect($forum->url());
    }

    public function merge(Request $request, int $thread): RedirectResponse
    {
        [$model] = $this->thread($request, $thread);
        $data = $request->validate(['into' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:500']]);
        [$into] = $this->thread($request, (int) $data['into'], field: 'into');
        $this->moderator->merge($request->user(), $model, $into, $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Merged into “{$into->subject}”."]);

        return redirect($into->url());
    }

    public function split(Request $request, int $thread): RedirectResponse
    {
        [$model, $forum] = $this->thread($request, $thread);
        $data = $request->validate([
            'posts' => ['required', 'array', 'min:1', 'max:500'],
            'posts.*' => ['integer'],
            'subject' => ['required', 'string', 'max:120'],
            'forum_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $to = isset($data['forum_id']) ? $this->destination($request, (int) $data['forum_id']) : $forum;
        $new = $this->moderator->split($request->user(), $model, array_values(array_map('intval', $data['posts'])), trim($data['subject']), $to, $data['reason'] ?? null);

        return redirect($new->url());
    }

    private function reason(Request $request): ?string
    {
        return $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;
    }

    /**
     * @return array{0: Post, 1: Forum}
     */
    private function post(Request $request, int $id): array
    {
        $model = Post::query()->with('thread')->findOrFail($id);
        $forum = $this->access->find($model->forum_id);

        abort_if($forum === null, 404);
        abort_unless($request->user()->isApproved() && $this->access->moderatesForum($request->user(), $forum), 403);

        return [$model, $forum];
    }

    /**
     * @return array{0: Thread, 1: Forum}
     */
    private function thread(Request $request, int $id, string $field = 'thread'): array
    {
        $model = Thread::query()->find($id);
        $forum = $model ? $this->access->find($model->forum_id) : null;

        if ($model === null || $forum === null) {
            $field === 'thread' ? abort(404) : throw ValidationException::withMessages([$field => 'No thread with that number.']);
        }

        abort_unless($request->user()->isApproved() && $this->access->moderatesForum($request->user(), $forum), 403);

        return [$model, $forum];
    }

    private function destination(Request $request, int $id): Forum
    {
        $to = $this->access->find($id);

        abort_if($to === null || $to->isCategory(), 422, 'Choose a forum, not a category.');
        abort_unless($this->access->moderatesForum($request->user(), $to), 403, 'You can only move threads into forums you moderate.');

        return $to;
    }
}
