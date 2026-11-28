<?php

namespace App\Messages;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Members can block an account from messaging them: the blocked account
 * can't start a conversation with them or add them to one. Conversations
 * they already share carry on (either can leave). Staff can't be blocked,
 * so members can always reach them.
 */
class Blocks
{
    public function block(User $user, User $blocked): void
    {
        if ($blocked->id === $user->id) {
            throw ValidationException::withMessages(['user' => 'You can’t block yourself.']);
        }

        if ($blocked->isStaff()) {
            throw ValidationException::withMessages(['user' => 'Staff can’t be blocked, so everyone can always reach them.']);
        }

        DB::table('account_blocks')->insertOrIgnore([
            'user_id' => $user->id,
            'blocked_user_id' => $blocked->id,
            'created_at' => now(),
        ]);
    }

    public function unblock(User $user, int $blockedId): void
    {
        DB::table('account_blocks')->where('user_id', $user->id)->where('blocked_user_id', $blockedId)->delete();
    }

    public function blocks(User $user, User $other): bool
    {
        return DB::table('account_blocks')->where('user_id', $user->id)->where('blocked_user_id', $other->id)->exists();
    }

    /**
     * Of these accounts, the ones that blocked the sender.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, int>
     */
    public function blockedBy(User $sender, array $userIds): array
    {
        if ($sender->isStaff()) {
            return [];
        }

        return DB::table('account_blocks')
            ->whereIn('user_id', $userIds)
            ->where('blocked_user_id', $sender->id)
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return array<int, int>
     */
    public function blockedIds(User $user): array
    {
        return DB::table('account_blocks')->where('user_id', $user->id)->pluck('blocked_user_id')->map(fn ($id) => (int) $id)->all();
    }
}
