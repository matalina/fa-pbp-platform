<?php

namespace App\Formatting;

use App\Models\Post;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Quotes of NSFW posts, for readers who can't see NSFW content: in the
 * rendered page the quote becomes the same short notice as the post, and
 * in the text offered for quoting the quote is left out.
 */
class NsfwQuotes
{
    public const NOTICE = 'This post is marked NSFW';

    /** @var array<int, bool> post id => NSFW (the post, or its thread) */
    private array $known = [];

    /**
     * @param  array<int, string>  $html
     * @return array<int, string>
     */
    public function hide(array $html): array
    {
        $ids = [];

        foreach ($html as $piece) {
            if (preg_match_all('#<cite><a href="/forums/p/(\d+)">#', $piece, $matches)) {
                $ids = [...$ids, ...array_map('intval', $matches[1])];
            }
        }

        $this->load($ids);

        return array_map(fn (string $piece) => $this->hideIn($piece), $html);
    }

    public function stripFromSource(string $text): string
    {
        if (! preg_match_all('/\[quote[^\]]*\bpid=[\'"]?(\d+)/i', $text, $matches)) {
            return $text;
        }

        $this->load(array_map('intval', $matches[1]));
        $parts = preg_split('/(\[quote[^\]]*\]|\[\/quote\])/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $out = '';
        $stack = [];

        foreach ($parts as $part) {
            if (preg_match('/^\[quote/i', $part)) {
                $hidden = (end($stack) === true)
                    || (preg_match('/\bpid=[\'"]?(\d+)/i', $part, $m) && ($this->known[(int) $m[1]] ?? false));
                $stack[] = $hidden;

                if (! $hidden) {
                    $out .= $part;
                }

                continue;
            }

            if (preg_match('/^\[\/quote\]$/i', $part) && $stack !== []) {
                if (! array_pop($stack)) {
                    $out .= $part;
                }

                continue;
            }

            if (! in_array(true, $stack, true)) {
                $out .= $part;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function load(array $ids): void
    {
        $missing = array_values(array_diff(array_unique($ids), array_keys($this->known)));

        if ($missing === []) {
            return;
        }

        $nsfw = Post::query()->whereIn('posts.id', $missing)
            ->join('threads', 'threads.id', '=', 'posts.thread_id')
            ->where(fn ($query) => $query->where('posts.is_nsfw', true)->orWhere('threads.is_nsfw', true))
            ->pluck('posts.id')->map(fn ($id) => (int) $id)->all();

        foreach ($missing as $id) {
            $this->known[$id] = in_array($id, $nsfw, true);
        }
    }

    private function hideIn(string $html): string
    {
        $hit = false;

        foreach ($this->known as $id => $nsfw) {
            if ($nsfw && str_contains($html, "<cite><a href=\"/forums/p/{$id}\">")) {
                $hit = true;
                break;
            }
        }

        if (! $hit) {
            return $html;
        }

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="fa-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        foreach (iterator_to_array($xpath->query('//blockquote[@class="fa-quote"]/cite/a') ?: []) as $link) {
            if (! $link instanceof DOMElement || ! preg_match('#^/forums/p/(\d+)$#', $link->getAttribute('href'), $m) || ! ($this->known[(int) $m[1]] ?? false)) {
                continue;
            }

            $quote = $link->parentNode?->parentNode;

            if ($quote instanceof DOMElement && $quote->parentNode !== null) {
                $notice = $dom->createElement('p', self::NOTICE);
                $notice->setAttribute('class', 'fa-nsfw-notice');
                $quote->parentNode->replaceChild($notice, $quote);
            }
        }

        $root = $dom->getElementById('fa-root');
        $out = '';

        foreach ($root === null ? [] : $root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return $out;
    }
}
