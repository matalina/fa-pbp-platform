<?php

namespace App\Http\Controllers;

use App\Comments\Comments;
use App\Forums\PostingIdentity;
use App\Models\Character;
use App\Models\Comment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Writing, editing and removing comments on character and wiki pages.
 */
class CommentController extends Controller
{
    public function __construct(private Comments $comments, private PostingIdentity $identities) {}

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->comments->canComment($request->user()), 403);

        $data = $request->validate([
            'target' => ['required', 'string', 'max:40'],
            'message' => ['required', 'string', 'max:'.Comment::MAX_MESSAGE],
            'identity' => ['required', 'string', 'max:40'],
        ]);

        $page = $this->comments->target($data['target'], $request->user());
        abort_if($page === null, 404);

        $as = $this->identities->resolve($request->user(), $data['identity'], includeShared: false);

        $comment = new Comment;
        $comment->forceFill([
            'commentable_type' => $page instanceof Character ? Comment::CHARACTER : Comment::WIKI_PAGE,
            'commentable_id' => $page->id,
            'user_id' => $request->user()->id,
            'character_id' => $as?->id,
            'message' => $data['message'],
        ])->save();

        return back();
    }

    public function update(Request $request, Comment $comment): RedirectResponse
    {
        $user = $request->user();
        abort_unless($comment->user_id === $user->id && $user->isApproved(), 403);

        $data = $request->validate(['message' => ['required', 'string', 'max:'.Comment::MAX_MESSAGE]]);
        $comment->forceFill(['message' => $data['message'], 'edited_at' => now(), 'edited_by' => $user->id])->save();

        return back();
    }

    public function destroy(Request $request, Comment $comment): RedirectResponse
    {
        $user = $request->user();
        abort_unless(($comment->user_id === $user->id && $user->isApproved()) || $this->comments->moderates($user), 403);

        $comment->delete();

        return back();
    }
}
