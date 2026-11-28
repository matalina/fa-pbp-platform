<?php

namespace App\Forums;

use App\Formatting\AttachmentRenderer;
use App\Formatting\NsfwQuotes;
use App\Formatting\PostFormatter;
use App\Models\Post;
use App\Models\Thread;
use App\Models\Upload;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Turns a page of posts into what the thread page shows. For readers who
 * can't see NSFW content, an NSFW-ticked post becomes a short notice with
 * nothing of its text, and quotes of such posts are hidden the same way.
 */
class PostCards
{
    public function __construct(
        private PostFormatter $formatter,
        private ForumAccess $access,
        private ThreadVisibility $visibility,
        private NsfwQuotes $nsfwQuotes,
    ) {}

    /**
     * @param  Collection<int, Post>  $posts
     * @return array<int, array<string, mixed>>
     */
    public function cards(Request $request, Thread $thread, Collection $posts, int $firstNumber): array
    {
        $user = $request->user();
        $adult = $this->visibility->canSeeNsfw($user);
        $forum = $this->access->find($thread->forum_id);
        $staff = $forum !== null && $this->access->moderatesForum($user, $forum);

        $shown = $adult ? $posts : $posts->reject(fn (Post $post) => $post->is_nsfw)->values();
        $shown->loadMissing(['user', 'character.owner', 'uploads', 'editor', 'pastLife']);
        $shown->loadCount('revisions');
        $html = $this->formatter->renderPosts($shown);

        if (! $adult) {
            $html = $this->nsfwQuotes->hide($html);
        }

        return $posts->values()->map(function (Post $post, int $index) use ($user, $html, $staff, $thread, $firstNumber, $adult) {
            $number = $firstNumber + $index;

            if ($post->is_nsfw && ! $adult) {
                return ['id' => $post->id, 'number' => $number, 'url' => $post->url(), 'hidden' => true];
            }

            $mine = $user !== null && $post->user_id === $user->id && $user->isApproved();
            $signature = $post->include_signature
                ? ($post->character !== null ? $post->character->signature : ($post->user?->isDeletedMember() ? null : $post->user?->signature))
                : null;

            return [
                'id' => $post->id,
                'number' => $number,
                'url' => $post->url(),
                'hidden' => false,
                'createdAt' => $post->created_at?->toIso8601String(),
                'editedAt' => $post->edited_at?->toIso8601String(),
                'html' => $html[$post->id],
                'signatureHtml' => $signature ? $this->formatter->renderText($signature, $post->character_id, $post->character?->name) : null,
                'author' => $post->pastLife !== null && $post->character !== null
                    ? Identity::pastLifeCard($post->pastLife, $post->character)
                    : Identity::card($post->user, $post->character, $post->author_name),
                // Shared characters are posted by many logins; staff see which one.
                'postedBy' => $staff && $post->character_id !== null && $post->character?->user_id !== $post->user_id
                    ? Identity::accountName($post->user)
                    : null,
                'isFirst' => $post->id === $thread->first_post_id,
                'isMine' => $mine,
                'isNsfw' => $post->is_nsfw,
                'canEdit' => $mine,
                'canChangeIdentity' => $mine,
                'isHidden' => $post->isHidden(),
                'canModerate' => $staff && $user?->isApproved(),
                'edit' => $post->edited_at === null ? null : [
                    // Who edited: the author, or a moderator (named).
                    'byAuthor' => $post->edited_by === null || $post->edited_by === $post->user_id,
                    'by' => $post->edited_by && $post->edited_by !== $post->user_id ? Identity::accountName($post->editor) : null,
                    'byModerator' => $post->edited_by_moderator,
                    'reason' => $post->edit_reason,
                    'historyUrl' => $post->revisions_count > 0 ? "/forums/p/{$post->id}/history" : null,
                ],
                'canToggleNsfw' => $mine || ($staff && $user?->isApproved()),
                'identity' => $post->past_life_id !== null ? PostingIdentity::pastLifeValue($post->past_life_id) : PostingIdentity::valueFor($post->character_id),
                // For quoting; quotes of NSFW posts are hidden from readers who can't see them.
                'source' => $adult ? $post->message : $this->nsfwQuotes->stripFromSource($post->message),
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
