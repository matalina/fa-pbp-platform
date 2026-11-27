<?php

namespace App\Enums;

/**
 * As in MyBB, categories and forums live in one table. Categories only hold
 * forums; forums hold threads and may hold sub-forums.
 */
enum ForumType: string
{
    case Category = 'category';
    case Forum = 'forum';
}
