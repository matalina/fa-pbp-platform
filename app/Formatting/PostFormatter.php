<?php

namespace App\Formatting;

use App\Models\Post;

/**
 * Turns what members typed into safe HTML.
 */
class PostFormatter
{
    /**
     * @param  iterable<Post>  $posts
     * @return array<int, string> post id => HTML
     */
    public function renderPosts(iterable $posts): array
    {
        $html = [];

        foreach ($posts as $post) {
            $html[$post->id] = $this->render($post->message, $post->format, $post->character_id);
        }

        return $html;
    }

    public function render(string $text, string $format, ?int $characterId = null): string
    {
        return nl2br(e($text));
    }
}
