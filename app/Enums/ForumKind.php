<?php

namespace App\Enums;

/**
 * In character or out of character. IC forums default the post-as menu to
 * a character; OOC forums default it to the account.
 */
enum ForumKind: string
{
    case Ic = 'ic';
    case Ooc = 'ooc';

    public function label(): string
    {
        return strtoupper($this->value);
    }
}
