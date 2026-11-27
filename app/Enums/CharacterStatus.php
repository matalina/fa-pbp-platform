<?php

namespace App\Enums;

enum CharacterStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Retired = 'retired';
}
