<?php

namespace App\Wiki;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The HTML the block editor reads and writes, cleaned to the site's own
 * small set of blocks before it is saved: paragraphs, headings, lists,
 * quotes, tables, images, galleries, columns, callouts, Quick facts,
 * embeds, a cover image and (for Wiki editors only) the HTML block.
 *
 * Our own blocks are elements with a data-type:
 *
 *   <figure data-type="image"><img src alt><figcaption>…</figcaption></figure>
 *   <div data-type="gallery"><img src alt>…</div>
 *   <div data-type="columns"><div data-type="column">…</div>…</div>
 *   <aside data-type="callout" data-label="…">…</aside>
 *   <div data-type="quick-facts" data-title="…" data-image="…"><dl><dt>…</dt><dd>…</dd>…</dl></div>
 *   <div data-type="embed" data-provider="youtube" data-id="…"></div>
 *   <div data-type="cover" data-position="50% 50%"><img src alt></div>
 *   <div data-type="html">…custom HTML…</div>
 *
 * There are no colour, font, size or background controls: everything
 * takes the theme's look. Anything else is unwrapped to its text.
 */
class WikiHtml
{
    public const BLOCKS = ['image', 'gallery', 'columns', 'column', 'callout', 'quick-facts', 'embed', 'cover', 'html'];

    /** Elements kept as they are (with the attributes listed). */
    private const ELEMENTS = [
        'p' => [], 'h2' => [], 'h3' => [], 'h4' => [],
        'ul' => [], 'ol' => ['start'], 'li' => [],
        'blockquote' => [], 'hr' => [], 'br' => [], 'pre' => [], 'code' => [],
        'strong' => [], 'em' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [],
        'a' => ['href', 'title'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan', 'colwidth'], 'td' => ['colspan', 'rowspan', 'colwidth'],
        'figure' => ['data-type', 'data-unsplash-name', 'data-unsplash-user', 'data-unsplash-photo'],
        'figcaption' => [],
        'img' => ['src', 'alt', 'width', 'height'],
        'div' => ['data-type', 'data-title', 'data-image', 'data-provider', 'data-id', 'data-position', 'data-ref'],
        'aside' => ['data-type', 'data-label'],
        'dl' => [], 'dt' => [], 'dd' => [],
    ];

    /** Old tags with a modern name. */
    private const RENAME = ['h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'ins' => 'u', 'tt' => 'code', 'kbd' => 'code', 'caption' => 'p'];

    /** Dropped with everything inside. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'noscript', 'template', 'svg', 'math', 'link', 'meta', 'head', 'title', 'video', 'audio', 'source', 'canvas'];

    /**
     * @param  bool  $allowHtmlBlocks  keep HTML blocks (Wiki editors and staff); otherwise they go
     */
    public function clean(string $html, bool $allowHtmlBlocks = false): string
    {
        $doc = self::parse($html);
        $body = $doc->body;

        if ($body === null) {
            return '';
        }

        // HTML blocks are cleaned on their own, more loosely, and put back after.
        $custom = [];

        foreach (iterator_to_array($body->querySelectorAll('div[data-type="html"]')) as $i => $block) {
            if ($allowHtmlBlocks && $block->parentNode !== null) {
                $custom[$i] = $this->cleanCustom($block->innerHTML);
                $placeholder = $doc->createElement('div');
                $placeholder->setAttribute('data-type', 'html');
                $placeholder->setAttribute('data-ref', (string) $i);
                $block->replaceWith($placeholder);
            } else {
                $block->remove();
            }
        }

        $this->normalise($body);

        $clean = $this->strict()->sanitize($body->innerHTML);

        $clean = (string) preg_replace_callback(
            '~<div data-type="html" data-ref="(\d+)"></div>~',
            fn (array $m) => isset($custom[(int) $m[1]]) ? '<div data-type="html">'.$custom[(int) $m[1]].'</div>' : '',
            $clean,
        );

        // Line breaks at the very start of a paragraph or cell are leftovers.
        $clean = (string) preg_replace('~<(p|li|td|th|dd)>(?:\s|<br\s*/?>)+~', '<$1>', $clean);

        // Empty paragraphs between blocks are the editor's, not content.
        return trim((string) preg_replace('~(?:<p>\s*(?:<br\s*/?>)?\s*</p>\s*)+$~', '', $clean));
    }

    /**
     * The page as plain text: for search, descriptions and comparing pages.
     */
    public static function plainText(string $html): string
    {
        $html = (string) preg_replace('~<(?:/p|/h[1-6]|/li|br\s*/?|/dt|/dd|/td|/th|/figcaption|/blockquote)>~i', '$0 ', $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    public static function parse(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
    }

    /**
     * Renames old tags, unwraps anything that isn't one of our elements
     * and checks our blocks' shapes, so the sanitiser only has to say no to
     * what's left.
     */
    private function normalise(Element $root): void
    {
        foreach (iterator_to_array($root->querySelectorAll('*')) as $element) {
            if ($element->parentNode === null) {
                continue;
            }

            $tag = strtolower($element->localName);

            if (in_array($tag, self::DROP, true)) {
                $element->remove();

                continue;
            }

            if (isset(self::RENAME[$tag])) {
                $element = self::rename($element, self::RENAME[$tag]);
                $tag = strtolower($element->localName);
            }

            $type = $element->getAttribute('data-type');

            if ($tag === 'div' && ! in_array($type, ['gallery', 'columns', 'column', 'quick-facts', 'embed', 'cover', 'html'], true)) {
                self::unwrap($element);

                continue;
            }

            if ($tag === 'aside' && $type !== 'callout') {
                self::unwrap($element);

                continue;
            }

            if ($tag === 'figure' && $type !== 'image') {
                $element->setAttribute('data-type', 'image');
            }

            if (! array_key_exists($tag, self::ELEMENTS)) {
                self::unwrap($element);

                continue;
            }

            if ($tag === 'div' && $type === 'embed') {
                if ($element->getAttribute('data-provider') !== 'youtube' || ! preg_match('/^[-\w]{11}$/', (string) $element->getAttribute('data-id'))) {
                    $element->remove();
                }
            }

            if ($tag === 'div' && $type === 'cover' && $element->querySelector('img') === null) {
                $element->remove();
            }

            if ($tag === 'img' && trim((string) $element->getAttribute('src')) === '') {
                $element->remove();
            }

            if ($tag === 'a' && preg_match('/^\s*(?:javascript|data|vbscript):/i', (string) $element->getAttribute('href'))) {
                $element->removeAttribute('href');
            }

            if ($tag === 'div' && $type === 'quick-facts' && $element->hasAttribute('data-image') && ! preg_match('#^(https?://|/)#i', (string) $element->getAttribute('data-image'))) {
                $element->removeAttribute('data-image');
            }

            if ($tag === 'div' && $type === 'cover' && ! preg_match('/^\d{1,3}% \d{1,3}%$/', (string) $element->getAttribute('data-position'))) {
                $element->removeAttribute('data-position');
            }
        }
    }

    private function cleanCustom(string $html): string
    {
        $doc = self::parse($html);
        $body = $doc->body;

        if ($body === null) {
            return '';
        }

        foreach (iterator_to_array($body->querySelectorAll('*')) as $element) {
            if ($element->parentNode === null) {
                continue;
            }

            if (in_array(strtolower($element->localName), self::DROP, true)) {
                $element->remove();

                continue;
            }

            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $value = strtolower($attribute->value);

                // No event handlers, and no styles that load from elsewhere (tracking).
                if (str_starts_with($name, 'on')
                    || ($name === 'style' && preg_match('/url\s*\(|expression|@import|behavior|javascript:/', $value))) {
                    $element->removeAttribute($attribute->name);
                }
            }
        }

        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowAttribute('class', '*')
            ->allowAttribute('id', '*')
            ->allowAttribute('style', '*')
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            ->withMaxInputLength(1_000_000);

        return trim((new HtmlSanitizer($config))->sanitize($body->innerHTML));
    }

    private function strict(): HtmlSanitizer
    {
        $config = (new HtmlSanitizerConfig)
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            ->withMaxInputLength(5_000_000);

        foreach (self::ELEMENTS as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }

        return new HtmlSanitizer($config);
    }

    private static function rename(Element $element, string $tag): Element
    {
        $new = $element->ownerDocument->createElement($tag);

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $new->setAttribute($attribute->name, $attribute->value);
        }

        while ($element->firstChild !== null) {
            $new->appendChild($element->firstChild);
        }

        $element->replaceWith($new);

        return $new;
    }

    public static function unwrap(Node $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }
}
