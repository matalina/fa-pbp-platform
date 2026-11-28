<?php

namespace App\Import\Site;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Turns the cleaned HTML of an old WordPress post into the Markdown a
 * forum post is written in: paragraphs, headings, bold and italics,
 * links, images, lists, quotes and rules. Anything else keeps its text.
 * Underline has no Markdown, so it stays the [u] BBCode, which forum
 * posts understand too.
 */
class HtmlToMarkdown
{
    public function convert(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>', LIBXML_NONET | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $body = $doc->getElementsByTagName('body')->item(0);
        $text = $body ? $this->blocks($body) : '';

        // Tidy: no runs of blank lines, no spaces before line ends.
        $text = (string) preg_replace("/[ \t]+\n/", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    private function blocks(DOMNode $node): string
    {
        $out = '';
        $inline = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && $this->isBlock($child)) {
                $out .= $this->flush($inline).$this->block($child);
                $inline = '';
            } else {
                $inline .= $this->inline($child);
            }
        }

        return $out.$this->flush($inline);
    }

    private function flush(string $inline): string
    {
        $inline = trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $inline));

        return $inline === '' ? '' : $inline."\n\n";
    }

    private function isBlock(DOMElement $el): bool
    {
        return in_array(strtolower($el->tagName), [
            'p', 'div', 'section', 'article', 'figure', 'blockquote', 'ul', 'ol', 'li', 'hr', 'pre', 'table', 'thead', 'tbody', 'tr', 'td', 'th',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'aside', 'header', 'footer', 'figcaption',
        ], true);
    }

    private function block(DOMElement $el): string
    {
        $tag = strtolower($el->tagName);

        return match (true) {
            $tag === 'hr' => "---\n\n",
            (bool) preg_match('/^h([1-6])$/', $tag, $m) => ($text = $this->inlineText($el)) === '' ? '' : str_repeat('#', max(2, (int) $m[1])).' '.$text."\n\n",
            $tag === 'blockquote' => $this->quote($el),
            $tag === 'ul', $tag === 'ol' => $this->listBlock($el, $tag === 'ol'),
            $tag === 'pre' => "```\n".rtrim($el->textContent)."\n```\n\n",
            $tag === 'figcaption' => ($text = $this->inlineText($el)) === '' ? '' : '*'.$text."*\n\n",
            default => $this->blocks($el),
        };
    }

    private function quote(DOMElement $el): string
    {
        $inner = trim($this->blocks($el));

        if ($inner === '') {
            return '';
        }

        return implode("\n", array_map(fn (string $line) => $line === '' ? '>' : '> '.$line, explode("\n", $inner)))."\n\n";
    }

    private function listBlock(DOMElement $el, bool $ordered): string
    {
        $out = '';
        $n = 1;

        foreach ($el->childNodes as $item) {
            if (! $item instanceof DOMElement || strtolower($item->tagName) !== 'li') {
                continue;
            }

            $text = trim((string) preg_replace("/\n{2,}/", "\n", $this->blocks($item)));

            if ($text === '') {
                continue;
            }

            $marker = $ordered ? ($n++).'. ' : '- ';
            $out .= $marker.str_replace("\n", "\n".str_repeat(' ', strlen($marker)), $text)."\n";
        }

        return $out === '' ? '' : $out."\n";
    }

    private function inlineText(DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            $text .= $this->inline($child);
        }

        return trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', str_replace("\n", ' ', $text)));
    }

    private function inline(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return $this->escape((string) preg_replace('/\s+/', ' ', $node->data));
        }

        if (! $node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if ($this->isBlock($node)) {
            return ' '.trim($this->blocks($node)).' ';
        }

        return match ($tag) {
            'br' => "  \n",
            'strong', 'b' => $this->wrap('**', $node),
            'em', 'i', 'cite' => $this->wrap('*', $node),
            's', 'del', 'strike' => $this->wrap('~~', $node),
            'u' => ($t = $this->inlineText($node)) === '' ? '' : "[u]{$t}[/u]",
            'code' => '`'.str_replace('`', '', $node->textContent).'`',
            'a' => $this->link($node),
            'img' => $this->image($node),
            'script', 'style', 'iframe' => '',
            default => $this->inlineText($node),
        };
    }

    /**
     * Bold, italics and the like hug their words; spaces just inside the
     * tag move outside it ("<em>word </em>(" keeps its space).
     */
    private function wrap(string $mark, DOMElement $el): string
    {
        $text = $this->inlineText($el);
        $raw = $el->textContent;
        $before = preg_match('/^\s/u', $raw) ? ' ' : '';
        $after = preg_match('/\s$/u', $raw) ? ' ' : '';

        return $text === '' ? $before.$after : $before.$mark.$text.$mark.$after;
    }

    private function link(DOMElement $el): string
    {
        $href = trim($el->getAttribute('href'));
        $text = $this->inlineText($el);

        if ($href === '' || ! preg_match('#^(https?://|/)#i', $href)) {
            return $text;
        }

        if ($text === '') {
            return '<'.$href.'>';
        }

        // An image that links somewhere keeps the image.
        return str_starts_with($text, '![') ? $text : '['.$text.']('.$this->url($href).')';
    }

    private function image(DOMElement $el): string
    {
        $src = trim($el->getAttribute('src'));

        if ($src === '' || ! preg_match('#^(https?://|/)#i', $src)) {
            return '';
        }

        $alt = trim(str_replace(['[', ']'], '', $el->getAttribute('alt')));

        return '!['.$alt.']('.$this->url($src).')';
    }

    private function url(string $url): string
    {
        return str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $url);
    }

    /**
     * Characters that would start Markdown or BBCode by accident.
     */
    private function escape(string $text): string
    {
        return (string) preg_replace('/([\\\\*_`\[\]])/', '\\\\$1', $text);
    }
}
