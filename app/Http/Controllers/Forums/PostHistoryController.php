<?php

namespace App\Http\Controllers\Forums;

use App\Formatting\PostFormatter;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Forums\ThreadVisibility;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostRevision;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A post's earlier versions, each with who replaced it and why. Public,
 * like the post itself (and as hidden as it is).
 */
class PostHistoryController extends Controller
{
    public function __invoke(Request $request, ForumAccess $access, ThreadVisibility $visibility, PostFormatter $formatter, int $post): Response
    {
        $user = $request->user();
        $model = Post::query()->with(['thread', 'revisions.editor', 'user', 'character'])->findOrFail($post);
        $forum = $access->find($model->forum_id);
        $moderator = $forum !== null && $access->moderatesForum($user, $forum);

        abort_if(
            $forum === null || ! $access->canView($user, $forum)
            || ! $visibility->canSeeThread($user, $model->thread, $moderator)
            || ($model->isHidden() && ! $moderator)
            || ($model->is_nsfw && ! $visibility->canSeeNsfw($user)),
            404,
        );

        return Inertia::render('forums/PostHistory', [
            'post' => [
                'id' => $model->id,
                'url' => $model->url(),
                'thread' => $model->thread->subject,
                'author' => Identity::name($model->user, $model->character, $model->author_name),
                'current' => $formatter->renderText($model->message, $model->character_id, $model->character?->name),
                'editedAt' => $model->edited_at?->toIso8601String(),
            ],
            'revisions' => $model->revisions->map(fn (PostRevision $r) => [
                'id' => $r->id,
                'subject' => $r->subject,
                'html' => $formatter->renderText($r->message, $model->character_id, $model->character?->name),
                'replacedAt' => $r->created_at?->toIso8601String(),
                'by' => $r->editor ? Identity::accountName($r->editor) : null,
                'byAuthor' => $r->edited_by !== null && $r->edited_by === $model->user_id,
                'byModerator' => $r->by_moderator,
                'reason' => $r->reason,
            ])->all(),
        ]);
    }
}
