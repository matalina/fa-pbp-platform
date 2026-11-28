<?php

namespace App\Http\Controllers\Forums;

use App\Forums\ForumAccess;
use App\Forums\ForumPresenter;
use App\Forums\PostAudience;
use App\Forums\PostingIdentity;
use App\Forums\PostWriter;
use App\Forums\Storylines;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Draft;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Starting threads, replying, editing your own posts and changing who
 * your own posts were made as.
 */
class PostingController extends Controller
{
    public const MAX_MESSAGE = 100_000;

    public function __construct(
        private ForumAccess $access,
        private PostingIdentity $identities,
        private PostWriter $writer,
        private ThreadVisibility $visibility,
    ) {}

    public function create(Request $request, ForumPresenter $presenter, int $forum): Response
    {
        $model = $this->postableForum($request, $forum);
        $user = $request->user();

        return Inertia::render('forums/NewThread', [
            'forum' => ['id' => $model->id, 'name' => $model->name, 'url' => $model->url(), 'kind' => $model->kind->value],
            'breadcrumb' => [...$presenter->breadcrumb($model), ['id' => $model->id, 'name' => $model->name, 'url' => $model->url()]],
            'identities' => $this->identities->options($user),
            'default' => $this->identities->default($user, $model),
            'draft' => Draft::forPage($user, "forum:{$model->id}"),
            'allowsNsfw' => true,
        ]);
    }

    public function store(Request $request, int $forum): RedirectResponse
    {
        $model = $this->postableForum($request, $forum);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:'.self::MAX_MESSAGE],
            'identity' => ['required', 'string'],
            'past_life_id' => ['nullable', 'integer'],
            // Linked threads: this one follows / comes before another.
            'follows' => ['nullable', 'integer', 'exists:threads,id'],
            'precedes' => ['nullable', 'integer', 'exists:threads,id'],
        ]);

        $as = $this->identities->resolve($request->user(), $data['identity']);
        $pastLife = $this->identities->checkPastLife($model, $as, $data['past_life_id'] ?? null);
        $links = array_filter(['follows' => $data['follows'] ?? null, 'precedes' => $data['precedes'] ?? null]);
        $others = Thread::query()->whereIn('id', $links)->get()->keyBy('id');

        // Only threads the writer can see (checked before anything is saved).
        foreach ($links as $id) {
            abort_unless($others->has($id) && app(PostAudience::class)->canSeeThread($request->user(), $others[$id]), 422, 'That linked thread wasn’t found.');
        }

        $thread = $this->writer->startThread($request->user(), $model, trim($data['subject']), $data['message'], $as, [
            'past_life_id' => $pastLife,
            ...$this->extraOptions($request, true),
        ]);

        foreach ($links as $direction => $id) {
            app(Storylines::class)->link($request->user(), $thread, $others[$id], $direction);
        }

        if ($request->boolean('scene_closed')) {
            $thread->forceFill(['is_scene_closed' => true])->save();
        }

        Draft::forget($request->user(), "forum:{$model->id}");

        return redirect($thread->url());
    }

    public function reply(Request $request, int $thread): RedirectResponse
    {
        $model = Thread::query()->findOrFail($thread);
        $forum = $this->access->find($model->forum_id);

        abort_if($forum === null || ! $this->visibility->canSeeThread($request->user(), $model), 404);
        abort_unless($this->access->canPost($request->user(), $forum), 403);
        abort_if($model->is_closed && ! $this->access->moderatesForum($request->user(), $forum), 403, 'This thread is closed.');

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.self::MAX_MESSAGE],
            'identity' => ['required', 'string'],
            'past_life_id' => ['nullable', 'integer'],
        ]);

        $as = $this->identities->resolve($request->user(), $data['identity']);
        $pastLife = $this->identities->checkPastLife($forum, $as, $data['past_life_id'] ?? null);

        $post = $this->writer->reply($request->user(), $model, $data['message'], $as, [
            'past_life_id' => $pastLife,
            ...$this->extraOptions($request, false),
        ]);

        Draft::forget($request->user(), "thread:{$model->id}");

        return redirect($post->url());
    }

    public function update(Request $request, int $post): RedirectResponse
    {
        $model = $this->ownPost($request, $post);
        // Members can edit their own posts at any time, closed threads included.
        $isFirst = $model->thread->first_post_id === $model->id;
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.self::MAX_MESSAGE],
            'subject' => [$isFirst ? 'required' : 'prohibited', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = trim((string) ($data['reason'] ?? ''));
        $this->writer->edit($request->user(), $model, $data['message'], isset($data['subject']) ? trim($data['subject']) : null, $reason === '' ? null : $reason);
        $this->afterEdit($request, $model);
        Draft::forget($request->user(), "post:{$model->id}");

        return redirect($model->url());
    }

    /**
     * Posted as the wrong one? Members can change who their own posts were
     * made as, but only to their own account or their own characters.
     */
    public function changeIdentity(Request $request, int $post): RedirectResponse
    {
        $model = $this->ownPost($request, $post);
        $data = $request->validate(['identity' => ['required', 'string']]);
        $as = $this->identities->resolve($request->user(), $data['identity'], includeShared: false);

        $this->writer->changeIdentity($model, $as);

        return redirect($model->url());
    }

    /**
     * The NSFW tick box: the whole thread when starting one, else this post.
     *
     * @return array<string, mixed>
     */
    protected function extraOptions(Request $request, bool $newThread): array
    {
        return ['nsfw' => $request->boolean('nsfw')];
    }

    protected function afterEdit(Request $request, Post $post): void {}

    private function postableForum(Request $request, int $forum): Forum
    {
        $model = $this->access->find($forum);

        abort_if($model === null || ! $this->access->canView($request->user(), $model), 404);
        abort_unless($this->access->canPost($request->user(), $model), 403);

        return $model;
    }

    private function ownPost(Request $request, int $post): Post
    {
        $model = Post::query()->visible()->with('thread')->findOrFail($post);
        $forum = $this->access->find($model->forum_id);
        $user = $request->user();

        abort_if($forum === null || ! $this->access->canView($user, $forum), 404);
        abort_unless($user->isApproved() && $model->user_id === $user->id, 403);

        return $model;
    }
}
