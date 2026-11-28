<?php

namespace App\Comments;

use App\Formatting\PostFormatter;
use App\Forums\ForumAccess;
use App\Forums\Identity;
use App\Forums\PostingIdentity;
use App\Models\Character;
use App\Models\Comment;
use App\Models\User;
use App\Models\WikiPage;

/**
 * Comments on character pages and wiki pages: anyone may read them where
 * they may read the page; approved members write them as their account or
 * one of their own characters. Authors edit or delete their own; forum
 * moderators delete any.
 */
class Comments
{
    public function __construct(private PostFormatter $formatter, private ForumAccess $access, private PostingIdentity $identities) {}

    /**
     * @return array{items: list<array<string, mixed>>, target: string, canComment: bool, identities: list<array<string, mixed>>}
     */
    public function forPage(string $type, int $id, ?User $viewer): array
    {
        $comments = Comment::query()->where('commentable_type', $type)->where('commentable_id', $id)
            ->with(['user', 'character.owner'])->orderBy('created_at')->orderBy('id')->get();
        $moderates = $this->access->moderates($viewer);
        $canComment = $this->canComment($viewer);

        return [
            'target' => "{$type}:{$id}",
            'items' => array_values($comments->map(fn (Comment $c) => [
                'id' => $c->id,
                'author' => Identity::card($c->user, $c->character),
                'html' => $this->formatter->renderText($c->message, $c->character_id, $c->character?->name),
                'source' => $c->message,
                'identity' => PostingIdentity::valueFor($c->character_id),
                'createdAt' => $c->created_at?->toIso8601String(),
                'editedAt' => $c->edited_at?->toIso8601String(),
                'canEdit' => $viewer !== null && $c->user_id === $viewer->id && $viewer->isApproved(),
                'canDelete' => $viewer !== null && (($c->user_id === $viewer->id && $viewer->isApproved()) || $moderates),
            ])->all()),
            'canComment' => $canComment,
            'identities' => $canComment ? $this->identities->options($viewer, includeShared: false) : [],
        ];
    }

    public function canComment(?User $user): bool
    {
        return $user !== null && $user->isApproved();
    }

    /**
     * The page a target string ("character:12", "wiki_page:5") stands for,
     * if it exists and the viewer may read it.
     */
    public function target(string $target, ?User $viewer): Character|WikiPage|null
    {
        if (! preg_match('/^(character|wiki_page):(\d{1,10})$/', $target, $m)) {
            return null;
        }

        if ($m[1] === Comment::CHARACTER) {
            $character = Character::query()->find((int) $m[2]);

            return $character !== null && $character->isPublic() ? $character : null;
        }

        $page = WikiPage::query()->wiki()->find((int) $m[2]);

        return $page !== null && ! $page->is_draft ? $page : null;
    }

    public function moderates(?User $user): bool
    {
        return $this->access->moderates($user);
    }
}
