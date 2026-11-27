<?php

namespace App\Enums;

/**
 * Who can view or post in a forum. Viewing can be "everyone"; posting is
 * at least "members" (approved accounts).
 */
enum ForumAccessLevel: string
{
    case Everyone = 'everyone';
    case Members = 'members';
    case Groups = 'groups';
}
