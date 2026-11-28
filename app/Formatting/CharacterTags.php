<?php

namespace App\Formatting;

use App\Models\Character;
use s9e\TextFormatter\Parser\Tag;

/**
 * Resolves the character a [speech], [text], [letter] or [scroll] tag
 * names, when the post is saved: [speech=Laszlo Kádár] and [speech=42]
 * both store id 42, so a later rename doesn't break the old post. An
 * unknown name or id stores 0 (the theme's text colour); no name means
 * whoever the post is written as.
 */
class CharacterTags
{
    /** @var array<string, int> */
    private static array $cache = [];

    public static function resolve(Tag $tag): bool
    {
        $attribute = strtolower($tag->getName());
        $who = $tag->hasAttribute($attribute) ? trim((string) $tag->getAttribute($attribute)) : '';
        $tag->removeAttribute('char');

        if ($who === '') {
            return true;
        }

        $tag->setAttribute('char', (string) self::lookup($who));

        return true;
    }

    public static function lookup(string $who): int
    {
        $key = ctype_digit($who) ? "#{$who}" : Character::keyFor($who);

        if (! array_key_exists($key, self::$cache)) {
            $query = Character::query();
            // A character's also-known-as name finds it too: its old MyBB
            // name ("Aeva" for "Aeva Morgan"), or its full name when its
            // name is a title ("Nikolai Brandon" for "Ascendancy").
            $id = ctype_digit($who)
                ? $query->whereKey((int) $who)->value('id')
                : ($query->where('name_key', $key)->value('id')
                    ?? Character::query()->where('alias_key', $key)->orderBy('id')->value('id'));

            self::$cache[$key] = (int) ($id ?? 0);
        }

        return self::$cache[$key];
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
