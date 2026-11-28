<?php

namespace App\Enums;

use App\Models\User;

/**
 * The kinds of in-app notification, from the spec's table. Each can be
 * turned off by the member (Settings → Notifications). Staff kinds are only
 * offered to those who can act on them.
 */
enum NotificationKind: string
{
    case Reply = 'reply';
    case Mention = 'mention';
    case Quote = 'quote';
    case Message = 'message';
    case Character = 'character';
    case Account = 'account';
    case Queue = 'queue';
    case Report = 'report';
    case Chat = 'chat';

    public function label(): string
    {
        return match ($this) {
            self::Reply => 'New replies in threads I’m subscribed to',
            self::Mention => 'Someone @mentions me or one of my characters',
            self::Quote => 'Someone quotes one of my posts',
            self::Message => 'New private messages and replies',
            self::Character => 'Staff approve or reject one of my characters',
            self::Account => 'Staff approve my account',
            self::Queue => 'Something is waiting in the approval queue',
            self::Report => 'A post is reported in a forum I moderate',
            self::Chat => 'Someone @mentions me or one of my characters in chat',
        };
    }

    /**
     * Whether this member could ever get this kind (for the settings page).
     */
    public function appliesTo(User $user): bool
    {
        return match ($this) {
            self::Queue => $user->can('review-queue'),
            self::Report => $user->can('moderate-any'),
            default => true,
        };
    }
}
