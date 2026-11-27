<?php

namespace App\Forums;

use App\Enums\ForumKind;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who a post is made as: the account itself ("account") or a character
 * ("character:42"). The post-as menu lists the account, the member's own
 * approved characters and the shared characters (forum-only NPCs).
 *
 * IC forums default to a character but allow the account (narrator or GM
 * posts); OOC forums default to the account.
 */
class PostingIdentity
{
    public const ACCOUNT = 'account';

    /**
     * @return list<array{value: string, label: string, shared: bool, light?: string|null, dark?: string|null}>
     */
    public function options(User $user, bool $includeShared = true): array
    {
        $characters = $this->characters($user, $includeShared);

        return [
            ['value' => self::ACCOUNT, 'label' => "{$user->name} (account)", 'shared' => false],
            ...$characters->map(fn (Character $character) => [
                'value' => self::characterValue($character->id),
                'label' => $character->is_shared ? "{$character->name} (shared)" : $character->name,
                'shared' => $character->is_shared,
                // Speech colours, for the editor's preview of [speech] and friends.
                'light' => $character->speech_color_light,
                'dark' => $character->speech_color_dark,
            ])->values()->all(),
        ];
    }

    /**
     * The menu's starting choice: in a thread, whoever the member last
     * posted as there; otherwise a character in IC forums (the one they
     * last posted as in character) and the account in OOC forums.
     */
    public function default(User $user, Forum $forum, ?Thread $thread = null): string
    {
        $allowed = array_column($this->options($user), 'value');
        $pick = fn (?string $value) => $value !== null && in_array($value, $allowed, true) ? $value : null;

        if ($thread !== null) {
            $last = Post::query()->where('thread_id', $thread->id)->where('user_id', $user->id)
                ->latest('id')->first(['character_id']);

            if ($last !== null && ($value = $pick($last->character_id ? self::characterValue($last->character_id) : self::ACCOUNT))) {
                return $value;
            }
        }

        if ($forum->kind !== ForumKind::Ic) {
            return self::ACCOUNT;
        }

        $lastIc = Post::query()
            ->join('forums', 'forums.id', '=', 'posts.forum_id')
            ->where('forums.kind', ForumKind::Ic->value)
            ->where('posts.user_id', $user->id)
            ->whereNotNull('posts.character_id')
            ->latest('posts.id')
            ->value('posts.character_id');

        if ($lastIc !== null && ($value = $pick(self::characterValue((int) $lastIc)))) {
            return $value;
        }

        $own = $this->characters($user, false)->first();

        return $own !== null ? self::characterValue($own->id) : self::ACCOUNT;
    }

    /**
     * The character a choice stands for (null for the account), checked
     * against what this member may post as.
     *
     * @throws ValidationException
     */
    public function resolve(User $user, string $value, bool $includeShared = true, string $field = 'identity'): ?Character
    {
        if ($value === self::ACCOUNT) {
            return null;
        }

        $id = str_starts_with($value, 'character:') ? (int) substr($value, 10) : 0;
        $character = $this->characters($user, $includeShared)->firstWhere('id', $id);

        if ($character === null) {
            throw ValidationException::withMessages([$field => 'You can’t post as that character.']);
        }

        return $character;
    }

    /**
     * Past lives belong to a character and can only be picked in forums
     * that allow them (the Past Lives forum). They become wiki pages in the
     * wiki phase; until then nothing can be picked, but the rule holds.
     *
     * @throws ValidationException
     */
    public function checkPastLife(Forum $forum, ?Character $character, ?int $pastLifeId): ?int
    {
        if ($pastLifeId === null) {
            return null;
        }

        if (! $forum->allows_past_lives || $character === null) {
            throw ValidationException::withMessages([
                'past_life_id' => 'A past life can only be posted as in the Past Lives forum, as one of your characters.',
            ]);
        }

        // The wiki phase checks the past life belongs to this character.
        throw ValidationException::withMessages(['past_life_id' => 'Past lives arrive with the wiki.']);
    }

    public static function characterValue(int $id): string
    {
        return "character:{$id}";
    }

    public static function valueFor(?int $characterId): string
    {
        return $characterId === null ? self::ACCOUNT : self::characterValue($characterId);
    }

    /**
     * @return Collection<int, Character>
     */
    private function characters(User $user, bool $includeShared): Collection
    {
        $query = Character::query()->forumPostAsFor($user)->orderBy('is_shared')->orderBy('name');

        if (! $includeShared) {
            $query->where('is_shared', false);
        }

        return $query->get();
    }
}
