<?php

namespace App\Characters;

use App\Auth\LegacyPasswords;
use App\Models\Character;
use App\Models\CharacterEvent;
use App\Models\Post;
use App\Models\Thread;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Claiming a character that ended up on another old login (an old account
 * that was never attached through Account Switcher).
 *
 * A member can claim one themselves with the old account's name and
 * password when that old login is unused: nobody has signed in to it on
 * the new site and it holds only that character. Its character, posts
 * and subscriptions then move over and the old login closes. Anything
 * else goes to staff as a request.
 */
class CharacterClaim
{
    /**
     * The character an old account name means: its name now, or its
     * also-known-as name (the MyBB name before the import's full name).
     */
    public function find(string $name): ?Character
    {
        $key = Character::keyFor($name);

        return Character::query()->where('name_key', $key)->first()
            ?? Character::query()->where('alias_key', $key)->orderBy('id')->first();
    }

    public function passwordMatches(Character $character, string $password): bool
    {
        if (LegacyPasswords::matches($password, $character->legacy_password, $character->legacy_salt, $character->legacy_password_type)) {
            return true;
        }

        $owner = $character->owner;

        return $owner !== null && $owner->password === null
            && LegacyPasswords::matches($password, $owner->legacy_password, $owner->legacy_salt, $owner->legacy_password_type);
    }

    /**
     * Why the member can't claim this one themselves, or null if they can.
     */
    public function refusal(Character $character, User $member): ?string
    {
        $owner = $character->owner;

        return match (true) {
            $character->is_shared => 'Shared characters belong to everyone and can’t be claimed.',
            $owner === null => 'This character has no login to move it from. Ask staff instead.',
            $owner->id === $member->id => 'This character is already on your login.',
            $owner->is_admin, $owner->isDeletedMember(), $owner->merged_into_id !== null,
            $owner->password !== null, $owner->welcomed_at !== null => 'Someone already uses the login this character is on. Ask staff to move it.',
            $owner->characters()->count() !== 1 => 'That old login holds more than one character. Ask staff to move it.',
            default => null,
        };
    }

    /**
     * Moves an unused old login's character, posts, subscriptions, files
     * and groups onto the member, and closes the old login.
     */
    public function takeOverLogin(Character $character, User $member, User $by): void
    {
        $old = $character->owner;
        abort_if($old === null || $old->id === $member->id, 409);

        DB::transaction(function () use ($old, $member, $by, $character) {
            Character::query()->where('user_id', $old->id)->update(['user_id' => $member->id]);
            Post::query()->where('user_id', $old->id)->update(['user_id' => $member->id]);
            Thread::query()->where('user_id', $old->id)->update(['user_id' => $member->id]);
            Thread::query()->where('last_poster_user_id', $old->id)->update(['last_poster_user_id' => $member->id]);
            Upload::query()->where('user_id', $old->id)->update(['user_id' => $member->id]);

            $mine = DB::table('thread_subscriptions')->where('user_id', $member->id)->pluck('thread_id')->all();
            DB::table('thread_subscriptions')->where('user_id', $old->id)->whereNotIn('thread_id', $mine)
                ->update(['user_id' => $member->id]);

            foreach (['thread_subscriptions', 'thread_reads', 'forum_reads', 'drafts'] as $table) {
                DB::table($table)->where('user_id', $old->id)->delete();
            }

            $member->groups()->syncWithoutDetaching($old->groups()->pluck('groups.id')->all());
            $old->groups()->detach();
            $member->flushPermissionCache();

            // The old login can never sign in again; its page redirects.
            $old->forceFill([
                'merged_into_id' => $member->id,
                'email' => null,
                'password' => null,
                'legacy_password' => null,
                'legacy_salt' => null,
                'legacy_password_type' => null,
                'remember_token' => null,
            ])->save();

            $character->events()->create([
                'user_id' => $by->id,
                'action' => CharacterEvent::CLAIMED,
                'note' => "Claimed by {$member->name}, with the old login {$old->name} and its posts.",
            ]);
        });
    }

    /**
     * Staff moving just the character, and the posts and threads the old
     * login wrote as it, when the old login stays (it's in use, or holds
     * other characters).
     */
    public function moveCharacter(Character $character, User $member, User $by): void
    {
        $old = $character->owner;

        DB::transaction(function () use ($old, $member, $by, $character) {
            $character->forceFill(['user_id' => $member->id])->save();

            if ($old !== null) {
                Post::query()->where('character_id', $character->id)->where('user_id', $old->id)->update(['user_id' => $member->id]);
                Thread::query()->where('character_id', $character->id)->where('user_id', $old->id)->update(['user_id' => $member->id]);
                Thread::query()->where('last_poster_character_id', $character->id)->where('last_poster_user_id', $old->id)
                    ->update(['last_poster_user_id' => $member->id]);
            }

            $character->events()->create([
                'user_id' => $by->id,
                'action' => CharacterEvent::CLAIMED,
                'note' => 'Moved to '.$member->name.($old ? " from {$old->name}" : '').' by staff.',
            ]);
        });
    }
}
