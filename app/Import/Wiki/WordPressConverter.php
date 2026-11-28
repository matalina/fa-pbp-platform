<?php

namespace App\Import\Wiki;

use App\Wiki\WikiHtml;
use Dom\Element;
use Dom\HTMLDocument;

/**
 * Turns a WordPress page (Gutenberg blocks, Otter and Jetpack blocks, or
 * old classic-editor HTML) into the block editor's own HTML: images,
 * galleries, covers, columns, Quick facts and so on. Images are pointed
 * at the copies brought home, links at their new addresses. What comes
 * out is cleaned like anything an editor saves.
 */
class WordPressConverter
{
    /** Hosts the WordPress media library has been served from. */
    public const MEDIA_HOSTS = ['thefirstage.org', 'www.thefirstage.org', 'thefirstage.just-us.net', 'www.thefirstage.just-us.net', 'wiki.thefirstage.org'];

    /** @var array<string, int> */
    public array $counts = [];

    /**
     * @param  callable(string): ?string  $image  an image's address (normalised) → its local copy
     * @param  callable(string): ?string  $link  an old link → its new address, or null to leave it
     */
    public function __construct(private $image, private $link, private WikiHtml $html = new WikiHtml) {}

    /**
     * @return array{html: string, stories: list<array{character: int, exclude: list<int>}>, classic: bool}
     */
    public function convert(string $content): array
    {
        $stories = [];

        // The story app's embed: the thread list it showed, minus excluded threads.
        $content = (string) preg_replace_callback('/\[character-story\s+char="(\d+)"(?:\s+exclude="([^"]*)")?\s*\]/i', function (array $m) use (&$stories) {
            $stories[] = [
                'character' => (int) $m[1],
                'exclude' => array_values(array_filter(array_map('intval', preg_split('/\D+/', $m[2] ?? '') ?: []))),
            ];

            return '';
        }, $content);
        $content = (string) preg_replace('/\[forthcoming\]/i', '<p><em>Forthcoming.</em></p>', $content);
        $content = (string) preg_replace('/\[gallery[^\]]*\]/i', '', $content);
        $content = (string) preg_replace('~\[caption[^\]]*\](.*?)\[/caption\]~is', '$1', $content);

        $classic = ! str_contains($content, '<!-- wp:');

        if ($classic) {
            $content = self::autop($content);
        } else {
            // HTML blocks: floated "Basic Stats" boxes become Quick facts below; the rest stay HTML blocks.
            $content = (string) preg_replace('~<!-- wp:html -->(.*?)<!-- /wp:html -->~s', '<div data-type="html">$1</div>', $content);
            $content = (string) preg_replace('~<!--\s*/?wp:.*?-->~s', '', $content);
        }

        $doc = WikiHtml::parse($content);
        $body = $doc->body;

        if ($body === null) {
            return ['html' => '', 'stories' => $stories, 'classic' => $classic];
        }

        $this->factBoxes($doc, $body);
        $this->covers($doc, $body);
        $this->mediaText($doc, $body);
        $this->galleries($doc, $body);
        $this->images($doc, $body);
        $this->layout($doc, $body);
        $this->links($body);
        $this->embeds($doc, $body);

        $html = $this->html->clean($body->innerHTML, allowHtmlBlocks: true);

        return ['html' => $html, 'stories' => $stories, 'classic' => $classic];
    }

    /**
     * Every image address a page uses, normalised, to fetch before converting.
     *
     * @return list<string>
     */
    public static function imageUrls(string $content): array
    {
        preg_match_all('~(?:src|data-url|href|"url")\s*[=:]\s*\\\\?"(https?://[^"\\\\\s]+)~i', $content, $m);
        $urls = [];

        foreach ($m[1] as $url) {
            $normal = self::normaliseMedia($url);

            if ($normal !== null && preg_match('/\.(jpe?g|png|gif|webp)$/i', $normal)) {
                $urls[$normal] = true;
            }
        }

        return array_keys($urls);
    }

    /**
     * A WordPress media address in one form: https://thefirstage.org/wp-content/uploads/…,
     * without Jetpack's image proxy (i0.wp.com) or its resize options.
     * Images on other sites are returned as they are; anything else is null.
     */
    public static function normaliseMedia(string $url): ?string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5);
        $url = (string) preg_replace('#^https?://i\d\.wp\.com/#i', 'https://', $url);
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        if ($host === '' || $path === '') {
            return null;
        }

        if (in_array($host, self::MEDIA_HOSTS, true) || preg_match('/(^|\.)thefirstage\.org$/', $host)) {
            return str_contains($path, '/wp-content/uploads/') ? 'https://thefirstage.org'.$path : null;
        }

        if (! preg_match('/\.(jpe?g|png|gif|webp)$/i', $path)) {
            return null;
        }

        return (isset($parts['scheme']) && strtolower($parts['scheme']) === 'http' ? 'http' : 'https').'://'.$host.$path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }

    /**
     * Classic-editor content: blank lines are paragraphs, single line breaks are <br>.
     */
    public static function autop(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $blocks = 'table|thead|tbody|tr|td|th|ul|ol|li|div|h[1-6]|blockquote|hr|figure|pre|dl|dt|dd|p';
        // Block tags start their own paragraph.
        $text = (string) preg_replace('~(<(?:'.$blocks.')[\s>/])~i', "\n\n$1", $text);
        $text = (string) preg_replace('~(</(?:'.$blocks.')>)~i', "$1\n\n", $text);
        $out = '';

        foreach (preg_split('/\n\s*\n/', $text) ?: [] as $chunk) {
            $chunk = trim($chunk);

            if ($chunk === '') {
                continue;
            }

            if (preg_match('~^</?(?:'.$blocks.')[\s>/]~i', $chunk)) {
                $out .= $chunk."\n";

                continue;
            }

            $out .= '<p>'.str_replace("\n", "<br>\n", $chunk)."</p>\n";
        }

        return $out;
    }

    /**
     * A floated box of "Label: value" lines (the old "Basic Stats" boxes
     * and bestiary sidebars) is a Quick facts block, with its image.
     */
    private function factBoxes(HTMLDocument $doc, Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('div')) as $box) {
            if ($box->parentNode === null || ! preg_match('/float\s*:\s*right/i', (string) $box->getAttribute('style'))) {
                continue;
            }

            $html = $box->innerHTML;

            if (preg_match_all('~<(strong|b)>\s*[^<:]{1,40}:?\s*</\1>~i', $html) < 2) {
                continue;
            }

            $title = null;
            $heading = $box->querySelector('h1, h2, h3, h4, h5');

            if ($heading !== null) {
                $title = trim((string) $heading->textContent);
                $heading->remove();
            }

            $img = $box->querySelector('img');
            $src = $img ? self::normaliseMedia((string) ($img->getAttribute('src') ?? '')) : null;
            $src = $src ? (($this->image)($src) ?? $src) : null;
            $img?->remove();

            // One "Label: value" per line.
            $text = (string) preg_replace('~<br\s*/?>|</p>|</li>|</div>~i', "\n", $box->innerHTML);
            $rows = [];

            foreach (explode("\n", $text) as $line) {
                if (! preg_match('~^\s*<(strong|b)>\s*(.*?)\s*</\1>\s*(.*)$~is', $line, $m)) {
                    continue;
                }

                $label = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5), " \t\n:");
                $value = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5), " \t\n:");

                if ($label !== '') {
                    $rows[] = [$label, $value];
                }
            }

            if (count($rows) < 2) {
                continue;
            }

            $facts = $doc->createElement('div');
            $facts->setAttribute('data-type', 'quick-facts');

            if ($title !== null && $title !== '' && ! preg_match('/^basic stats$/i', $title)) {
                $facts->setAttribute('data-title', $title);
            }

            if ($src !== null) {
                $facts->setAttribute('data-image', $src);
            }

            $dl = $doc->createElement('dl');

            foreach ($rows as [$label, $value]) {
                $dt = $doc->createElement('dt');
                $dt->textContent = $label;
                $dd = $doc->createElement('dd');
                $dd->textContent = $value;
                $dl->append($dt, $dd);
            }

            $facts->appendChild($dl);

            // An HTML block that was only this box goes with it.
            $wrapper = $box->parentNode;
            $box->replaceWith($facts);

            if ($wrapper instanceof Element && $wrapper->getAttribute('data-type') === 'html') {
                WikiHtml::unwrap($wrapper);
            }

            $this->count('quick_facts');
        }
    }

    private function covers(HTMLDocument $doc, Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('.wp-block-cover')) as $cover) {
            if ($cover->parentNode === null) {
                continue;
            }

            $img = $cover->querySelector('img.wp-block-cover__image-background, img');
            $src = $img ? $this->localImage((string) $img->getAttribute('src')) : null;
            $inner = $cover->querySelector('.wp-block-cover__inner-container');
            $after = [];

            if ($inner !== null) {
                foreach (iterator_to_array($inner->childNodes) as $child) {
                    if (trim((string) $child->textContent) !== '' || ($child instanceof Element && $child->querySelector('img') !== null)) {
                        $after[] = $child;
                    }
                }
            }

            $block = null;

            if ($src !== null) {
                $block = $doc->createElement('div');
                $block->setAttribute('data-type', 'cover');
                $position = $img->getAttribute('data-object-position');

                if ($position && preg_match('/^(\d{1,3})%\s+(\d{1,3})%$/', $position, $m)) {
                    $block->setAttribute('data-position', "{$m[1]}% {$m[2]}%");
                }

                $image = $doc->createElement('img');
                $image->setAttribute('src', $src);
                $image->setAttribute('alt', (string) ($img->getAttribute('alt') ?? ''));
                $block->appendChild($image);
                $this->count('covers');
            }

            $parent = $cover->parentNode;

            foreach ($block !== null ? [$block, ...$after] : $after as $node) {
                $parent->insertBefore($node, $cover);
            }

            $cover->remove();
        }
    }

    private function mediaText(HTMLDocument $doc, Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('.wp-block-media-text')) as $block) {
            $columns = $doc->createElement('div');
            $columns->setAttribute('data-type', 'columns');
            $media = $doc->createElement('div');
            $media->setAttribute('data-type', 'column');
            $text = $doc->createElement('div');
            $text->setAttribute('data-type', 'column');

            $img = $block->querySelector('.wp-block-media-text__media img');

            if ($img !== null) {
                $media->appendChild($this->figure($doc, (string) $img->getAttribute('src'), (string) $img->getAttribute('alt'), null));
            }

            $content = $block->querySelector('.wp-block-media-text__content');

            if ($content !== null) {
                while ($content->firstChild !== null) {
                    $text->appendChild($content->firstChild);
                }
            }

            // Image on the right in WordPress stays on the right.
            str_contains((string) $block->getAttribute('class'), 'has-media-on-the-right')
                ? $columns->append($text, $media)
                : $columns->append($media, $text);
            $block->replaceWith($columns);
            $this->count('media_text');
        }
    }

    private function galleries(HTMLDocument $doc, Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('.wp-block-jetpack-tiled-gallery, .wp-block-gallery, .wp-block-jetpack-slideshow, .tiled-gallery, .gallery')) as $gallery) {
            if ($gallery->parentNode === null) {
                continue;
            }

            $block = $doc->createElement('div');
            $block->setAttribute('data-type', 'gallery');

            foreach (iterator_to_array($gallery->querySelectorAll('img')) as $img) {
                $src = $this->localImage((string) ($img->getAttribute('data-url') ?: $img->getAttribute('src')));

                if ($src === null) {
                    continue;
                }

                $image = $doc->createElement('img');
                $image->setAttribute('src', $src);
                $image->setAttribute('alt', (string) ($img->getAttribute('alt') ?? ''));
                $block->appendChild($image);
            }

            $caption = $gallery->querySelector('figcaption.blocks-gallery-caption');

            if ($block->childElementCount > 0) {
                $gallery->replaceWith($block);
                $this->count('galleries');

                if ($caption !== null && trim((string) $caption->textContent) !== '') {
                    $p = $doc->createElement('p');
                    $p->textContent = trim((string) $caption->textContent);
                    $block->after($p);
                }
            } else {
                $gallery->remove();
            }
        }
    }

    private function images(HTMLDocument $doc, Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('img')) as $img) {
            if ($img->parentNode === null || $img->closest('[data-type="gallery"], [data-type="cover"], [data-type="html"], figure[data-type="image"]') !== null) {
                continue;
            }

            $figure = $img->closest('figure');
            $caption = $figure?->querySelector('figcaption');
            $src = (string) $img->getAttribute('src');
            $new = $this->figure($doc, $src, (string) ($img->getAttribute('alt') ?? ''), $caption ? trim((string) $caption->textContent) : null);

            if ($figure !== null) {
                $figure->replaceWith($new);
            } else {
                // A bare image inside a paragraph (or a link) becomes its own block after it.
                $top = $img;

                while ($top->parentElement !== null && $top->parentElement !== $body && ! in_array(strtolower($top->parentElement->localName), ['li', 'td', 'th', 'blockquote'], true)
                    && $top->parentElement->getAttribute('data-type') === null) {
                    $top = $top->parentElement;
                }

                $img->remove();
                $top->after($new);
            }
        }
    }

    private function figure(HTMLDocument $doc, string $src, string $alt, ?string $caption): Element
    {
        $figure = $doc->createElement('figure');
        $figure->setAttribute('data-type', 'image');
        $img = $doc->createElement('img');
        $img->setAttribute('src', $this->localImage($src) ?? $src);
        $img->setAttribute('alt', $alt);
        $figure->appendChild($img);

        if ($caption !== null && $caption !== '') {
            $figcaption = $doc->createElement('figcaption');
            $figcaption->textContent = $caption;
            $figure->appendChild($figcaption);
        }

        $this->count('images');

        return $figure;
    }

    /**
     * Columns, accordions and tabs, quotes, verse and spacers.
     */
    private function layout(HTMLDocument $doc, Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('.wp-block-columns, .wp-block-themeisle-blocks-advanced-columns')) as $columns) {
            $columns->setAttribute('data-type', 'columns');
            $columns->removeAttribute('class');

            foreach (iterator_to_array($columns->children) as $column) {
                if (preg_match('/wp-block-(themeisle-blocks-advanced-)?column\b/', (string) $column->getAttribute('class'))) {
                    $column->setAttribute('data-type', 'column');
                } else {
                    // Otter's inner wrapper: its columns are one level down.
                    foreach (iterator_to_array($column->querySelectorAll('.wp-block-themeisle-blocks-advanced-column')) as $inner) {
                        $inner->setAttribute('data-type', 'column');
                        $columns->appendChild($inner);
                    }

                    $column->remove();
                }
            }

            // A "columns" block of one column is just its content.
            if ($columns->children->length < 2) {
                foreach (iterator_to_array($columns->children) as $column) {
                    WikiHtml::unwrap($column);
                }

                WikiHtml::unwrap($columns);
            }
        }

        // Accordions and tabs: each item's title becomes a heading over its content.
        foreach (iterator_to_array($body->querySelectorAll('summary, .wp-block-themeisle-blocks-tabs-item__header, .wp-block-themeisle-blocks-accordion-item__title')) as $title) {
            if ($title->parentNode === null) {
                continue;
            }

            $h3 = $doc->createElement('h3');
            $h3->textContent = trim((string) $title->textContent);
            $title->replaceWith($h3);
        }

        foreach (iterator_to_array($body->querySelectorAll('.wp-block-pullquote')) as $quote) {
            $blockquote = $doc->createElement('blockquote');

            foreach (iterator_to_array($quote->querySelectorAll('p')) as $p) {
                $blockquote->appendChild($p);
            }

            $quote->replaceWith($blockquote);
        }

        foreach (iterator_to_array($body->querySelectorAll('pre.wp-block-verse')) as $verse) {
            $p = $doc->createElement('p');
            $p->innerHTML = str_replace("\n", '<br>', $verse->innerHTML);
            $verse->replaceWith($p);
        }

        foreach (iterator_to_array($body->querySelectorAll('.wp-block-spacer')) as $spacer) {
            $spacer->remove();
        }

        foreach (iterator_to_array($body->querySelectorAll('figure.wp-block-table')) as $table) {
            $caption = $table->querySelector('figcaption');

            if ($caption !== null) {
                $p = $doc->createElement('p');
                $p->textContent = trim((string) $caption->textContent);
                $table->after($p);
                $caption->remove();
            }

            WikiHtml::unwrap($table);
        }
    }

    private function links(Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('a[href]')) as $a) {
            $href = (string) $a->getAttribute('href');
            $media = self::normaliseMedia($href);

            if ($media !== null && ($local = ($this->image)($media)) !== null) {
                $a->setAttribute('href', $local);
                $this->count('links_to_media');

                continue;
            }

            $new = ($this->link)($href);

            if ($new !== null && $new !== $href) {
                $a->setAttribute('href', $new);
                $this->count('links_rewritten');
            }
        }
    }

    /**
     * YouTube iframes (in HTML blocks or old content) become embeds.
     */
    private function embeds(HTMLDocument $doc, Element $body): void
    {
        foreach (iterator_to_array($body->querySelectorAll('iframe[src]')) as $iframe) {
            if (preg_match('#youtube(?:-nocookie)?\.com/embed/([-\w]{11})#', (string) $iframe->getAttribute('src'), $m)) {
                $embed = $doc->createElement('div');
                $embed->setAttribute('data-type', 'embed');
                $embed->setAttribute('data-provider', 'youtube');
                $embed->setAttribute('data-id', $m[1]);
                $html = $iframe->closest('[data-type="html"]');
                ($html !== null && trim((string) $html->textContent) === '' && $html->querySelectorAll('iframe')->length === 1 ? $html : $iframe)->replaceWith($embed);
                $this->count('embeds');
            }
        }
    }

    private function localImage(string $src): ?string
    {
        $normal = self::normaliseMedia($src);

        if ($normal === null) {
            return $src !== '' && preg_match('#^(https?:)?//|^/#', $src) ? $src : null;
        }

        $local = ($this->image)($normal);

        if ($local === null) {
            $this->count('images_not_fetched');
        }

        return $local ?? $normal;
    }

    private function count(string $key): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }
}
