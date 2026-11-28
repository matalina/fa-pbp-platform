<?php

namespace App\Forums;

use App\Actions\Accounts\DeleteMember;
use App\Models\Character;
use App\Models\User;
use App\Models\WikiPage;

/**
 * How a post or thread shows who made it: the character it was posted as,
 * or the account. A deleted member's account shows as "Deleted member";
 * their characters keep their names.
 */
class Identity
{
    public static function name(?User $user, ?Character $character, ?string $fallback = null): string
    {
        if ($character !== null) {
            return $character->name;
        }

        return $user === null && $fallback ? $fallback : self::accountName($user);
    }

    public static function accountName(?User $user): string
    {
        if ($user === null) {
            return 'Unknown member';
        }

        return $user->isDeletedMember() ? DeleteMember::DISPLAY_NAME : $user->name;
    }

    /**
     * @return array{kind: string, name: string, initials: string, avatar: string|null, subtitle: string, characterId: int|null, url: string|null}
     */
    public static function card(?User $user, ?Character $character, ?string $fallback = null): array
    {
        $name = self::name($user, $character, $fallback);

        if ($character !== null) {
            $subtitle = $character->is_shared
                ? 'Shared character'
                : 'Character of '.self::accountName($character->owner);
        } else {
            $subtitle = $user === null ? 'Guest' : 'Account';
        }

        return [
            'kind' => $character !== null ? 'character' : 'account',
            'name' => $name,
            'initials' => self::initials($name),
            'avatar' => self::avatarUrl($character !== null ? $character->avatar : ($user?->isDeletedMember() ? null : $user?->avatar)),
            'subtitle' => $subtitle,
            'characterId' => $character?->id,
            // The character's page, or the account's (not for guests or deleted members).
            'url' => $character !== null
                ? $character->url()
                : ($user !== null && ! $user->isDeletedMember() ? $user->profileUrl() : null),
        ];
    }

    /**
     * A post written as a past life: the past life's name and avatar,
     * linked to its wiki page, noted as an earlier life of the character
     * (whose speech colours it uses).
     *
     * @return array{kind: string, name: string, initials: string, avatar: string|null, subtitle: string, characterId: int|null, url: string|null}
     */
    public static function pastLifeCard(WikiPage $page, Character $character): array
    {
        return [
            'kind' => 'past-life',
            'name' => $page->title,
            'initials' => self::initials($page->title),
            'avatar' => self::avatarUrl($page->past_life_avatar),
            'subtitle' => "Past life of {$character->name}",
            'characterId' => $character->id,
            'url' => $page->url(),
            'pastLifeOf' => ['name' => $character->name, 'url' => $character->url()],
        ];
    }

    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $letters = array_map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)), array_slice($words, 0, 2));

        return implode('', $letters) ?: '?';
    }

    /**
     * Avatars are either a full address (an upload, or another site) or a
     * MyBB-relative path that the import has not brought across yet.
     */
    public static function avatarUrl(?string $avatar): ?string
    {
        if ($avatar === null || $avatar === '') {
            return null;
        }

        if (str_starts_with($avatar, '/') || preg_match('#^https?://#i', $avatar)) {
            return $avatar;
        }

        return null;
    }
}
