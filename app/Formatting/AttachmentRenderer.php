<?php

namespace App\Formatting;

/**
 * Fills [attachment=N] placeholders with their file from the uploads
 * library.
 */
class AttachmentRenderer
{
    public function fill(string $html): string
    {
        return (string) preg_replace(
            '/<span class="fa-attachment" data-fa-upload="(\d+)"><\/span>/',
            '<a class="fa-attachment" href="/files/$1">Attachment $1</a>',
            $html,
        );
    }
}
