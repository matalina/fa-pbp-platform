<?php

namespace App\Broadcasting;

use App\Models\User;

/**
 * App.Models.User.{id}: a member's own notifications, for that member only.
 */
class UserChannel
{
    public function join(User $user, int $id): bool
    {
        return $user->id === $id && ! $user->isDeletedMember();
    }
}
