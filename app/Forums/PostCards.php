<?php

namespace App\Forums;

use App\Formatting\AttachmentRenderer;
use App\Formatting\PostFormatter;
use App\Models\Post;
use App\Models\Thread;
use App\Models\Upload;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Turns a page of posts into what the thread page shows.
 */
class PostCards
{
    public function __construct(
        private PostFormatter $formatter,
        private ForumAccess $access,
    ) {}

    /**
     * @param  Collection<int, Post>  $posts
     * @return array<int, array<string, mixed>>
     */
    public function cards(Request $request, Thread $thread, Collection $posts, int $firstNumber): array
    {
        $user = $request->user();
        $posts->loadMissing(['user', 'character.owner', 'uploads']);
        $html = $this->formatter->renderPosts($posts);
        $staff = $this->access->moderates($user);

        return $posts->values()->map(function (Post $post, int $index) use ($user, $html, $staff, $thread, $firstNumber) {
            $mine = $user !== null && $post->user_id === $user->id && $user->isApproved();
            $signature = $post->include_signature
                ? ($post->character !== null ? $post->character->signature : ($post->user?->isDeletedMember() ? null : $post->user?->signature))
                : null;

            return [
                'id' => $post->id,
                'number' => $firstNumber + $index,
                'url' => $post->url(),
                'createdAt' => $post->created_at?->toIso8601String(),
                'editedAt' => $post->edited_at?->toIso8601String(),
                'html' => $html[$post->id],
                'signatureHtml' => $signature ? $this->formatter->renderText($signature, $post->character_id, $post->character?->name) : null,
                'author' => Identity::card($post->user, $post->character),
                // Shared characters are posted by many logins; staff see which one.
                'postedBy' => $staff && $post->character_id !== null && $post->character?->user_id !== $post->user_id
                    ? Identity::accountName($post->user)
                    : null,
                'isFirst' => $post->id === $thread->first_post_id,
                'isMine' => $mine,
                'canEdit' => $mine && ! $thread->is_closed,
                'canChangeIdentity' => $mine,
                'identity' => PostingIdentity::valueFor($post->character_id),
                'source' => $post->message,
                'format' => $post->format,
                // Attached files not already placed in the text with [attachment=N].
                'attachments' => $post->uploads
                    ->reject(fn (Upload $upload) => in_array($upload->id, AttachmentRenderer::referencedIds($post->message), true))
                    ->map(fn (Upload $upload) => $upload->toCard())
                    ->values()->all(),
            ];
        })->all();
    }
}
