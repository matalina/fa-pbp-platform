<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Something FAbot says: a welcome when someone joins a channel, or a
 * saying when someone talks to it. {name} is replaced by whoever it is
 * talking to.
 *
 * @property int $id
 * @property string $kind
 * @property string $text
 */
#[Fillable(['kind', 'text'])]
class ChatBotLine extends Model
{
    public const WELCOME = 'welcome';

    public const SAYING = 'saying';
}
