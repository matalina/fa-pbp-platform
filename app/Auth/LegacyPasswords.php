<?php

namespace App\Auth;

use App\Models\Character;
use App\Models\User;

/**
 * Old MyBB passwords keep working: they are checked the first time a member
 * logs in to the new site and then replaced by a modern hash.
 */
class LegacyPasswords
{
    /** MyBB 1.8: md5(md5(salt) . md5(password)). */
    public const MYBB = 'mybb';

    /**
     * Hashes left by the 2018 move to MyBB (passwordconverttype "homebrew").
     * Assumed to be md5(password): unverified, as nobody with one has logged
     * in since. If it is wrong those members use password reset instead.
     */
    public const HOMEBREW = 'homebrew';

    public static function matches(string $password, ?string $hash, ?string $salt, ?string $type): bool
    {
        if ($hash === null || $hash === '' || $password === '') {
            return false;
        }

        $expected = match ($type) {
            self::MYBB => md5(md5((string) $salt).md5($password)),
            self::HOMEBREW => md5($password),
            default => null,
        };

        return $expected !== null && hash_equals(strtolower($hash), $expected);
    }

    /**
     * Checks an old password for a login that has not set a new one yet:
     * the login's own old password, or that of any character it owns.
     */
    public function verifyLogin(User $user, string $password): bool
    {
        if ($user->password !== null) {
            return false;
        }

        if (self::matches($password, $user->legacy_password, $user->legacy_salt, $user->legacy_password_type)) {
            return true;
        }

        return $user->characters()
            ->whereNotNull('legacy_password')
            ->get(['id', 'legacy_password', 'legacy_salt', 'legacy_password_type'])
            ->contains(fn (Character $character) => self::matches(
                $password, $character->legacy_password, $character->legacy_salt, $character->legacy_password_type,
            ));
    }

    /**
     * Old forum logins used the character's name: accept a character name and
     * that character's old password while its login has no new password.
     */
    public function loginForCharacter(string $name, string $password): ?User
    {
        $character = Character::where('name_key', Character::keyFor($name))->whereNotNull('user_id')->first();

        if (! $character || $character->owner === null || $character->owner->password !== null || $character->owner->isDeletedMember()) {
            return null;
        }

        return self::matches($password, $character->legacy_password, $character->legacy_salt, $character->legacy_password_type)
            ? $character->owner
            : null;
    }

    /**
     * Replace the old password with a modern hash and forget the old one.
     */
    public function upgrade(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'legacy_password' => null,
            'legacy_salt' => null,
            'legacy_password_type' => null,
        ])->save();
    }
}
