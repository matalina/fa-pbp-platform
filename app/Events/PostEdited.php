<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A post's text changed. Carries the @mentions it had before, so only
 * people newly mentioned are told.
 */
class PostEdited
{
    use Dispatchable;

    /**
     * @param  array<int, array{kind: string, id: int}>  $mentionsBefore
     */
    public function __construct(public int $postId, public array $mentionsBefore) {}
}
