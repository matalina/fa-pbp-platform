<?php

namespace App\Enums;

enum ChannelerLevel: string
{
    case Learner = 'learner';
    case New = 'new';
    case Adept = 'adept';
    case Expert = 'expert';
    case Master = 'master';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
