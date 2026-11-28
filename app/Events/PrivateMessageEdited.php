<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A private message's text changed. Carries the @mentions it had before,
 * so only participants newly mentioned are told.
 */
class PrivateMessageEdited
{
    use Dispatchable;

    /**
     * @param  array<int, array{kind: string, id: int}>  $mentionsBefore
     */
    public function __construct(public int $messageId, public array $mentionsBefore) {}
}
