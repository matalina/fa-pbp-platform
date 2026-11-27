<?php

namespace App\Enums;

/**
 * Where a login stands with staff. New sign-ups wait as pending until staff
 * approve them; until then they can read and draft but not post.
 */
enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
