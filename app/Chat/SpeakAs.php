<?php

namespace App\Chat;

use App\Models\Character;
use App\Models\ChatChannel;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Who a member can speak as in a channel: their account (OOC channels
 * only) or one of their own approved characters. Shared NPCs such as
 * Legione Sumus, and past lives, are never offered in chat
 * (Character::chatSpeakAsFor).
 */
class SpeakAs
{
    public const ACCOUNT = 'account';

    /**
     * @return Collection<int, Character>
     */
    public function characters(User $user): Collection
    {
        return Character::query()->chatSpeakAsFor($user)->orderBy('name')->get();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function options(User $user, ChatChannel $channel): array
    {
        $options = $channel->is_ic ? [] : [['value' => self::ACCOUNT, 'label' => $user->name.' (account)']];

        foreach ($this->characters($user) as $character) {
            $options[] = ['value' => 'c'.$character->id, 'label' => $character->name];
        }

        return $options;
    }

    /**
     * The character for a choice from options(), or null for the account.
     * Anything not on offer is refused.
     */
    public function resolve(User $user, ChatChannel $channel, ?string $value, string $field = 'as'): ?Character
    {
        $value = (string) $value;

        if ($value === self::ACCOUNT || $value === '') {
            if ($channel->is_ic) {
                throw ValidationException::withMessages([$field => 'IC channels allow characters only.']);
            }

            return null;
        }

        $character = preg_match('/^c(\d+)$/', $value, $m)
            ? Character::query()->chatSpeakAsFor($user)->find((int) $m[1])
            : null;

        if ($character === null) {
            throw ValidationException::withMessages([$field => 'You can’t speak as that character here.']);
        }

        return $character;
    }
}
