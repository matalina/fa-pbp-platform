<?php

namespace App\Wiki;

use App\Models\Character;
use App\Models\WikiPage;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns a page's stored HTML into what readers see: headings get anchors
 * for the "On this page" list, the first Quick facts block moves beside
 * the text, a cover at the top becomes the page's hero, YouTube embeds
 * wait for the reader to press play, Unsplash photos get their credit,
 * and links to other pages follow renames (a character's old wiki page
 * goes to its profile) or show as missing.
 */
class WikiRenderer
{
    /**
     * @return array{html: string, toc: list<array{id: string, text: string}>, facts: array{title: string|null, image: string|null, rows: list<array{label: string, value: string}>}|null, cover: array{src: string, alt: string, position: string|null}|null}
     */
    public function render(string $content, bool $extract = true): array
    {
        $doc = WikiHtml::parse($content);
        $body = $doc->body;

        if ($body === null) {
            return ['html' => '', 'toc' => [], 'facts' => null, 'cover' => null];
        }

        $cover = $extract ? $this->cover($body) : null;
        $facts = null;
        $toc = [];
        $ids = [];

        foreach (iterator_to_array($body->querySelectorAll('div[data-type="quick-facts"]')) as $i => $block) {
            if ($extract && $i === 0 && $block->parentNode === $body) {
                $facts = $this->facts($block);
                $block->remove();

                continue;
            }

            $this->renderFacts($doc, $block);
        }

        foreach (iterator_to_array($body->querySelectorAll('h2, h3')) as $heading) {
            $text = trim((string) $heading->textContent);
            $id = Str::slug($text) ?: 'section';

            for ($n = 2, $base = $id; isset($ids[$id]); $n++) {
                $id = "{$base}-{$n}";
            }

            $ids[$id] = true;
            $heading->setAttribute('id', $id);

            if (strtolower($heading->localName) === 'h2' && $text !== '') {
                $toc[] = ['id' => $id, 'text' => $text];
            }
        }

        foreach (iterator_to_array($body->querySelectorAll('div[data-type="cover"]')) as $block) {
            $this->renderCover($doc, $block);
        }

        foreach (iterator_to_array($body->querySelectorAll('div[data-type="embed"]')) as $block) {
            $this->renderEmbed($doc, $block);
        }

        foreach (iterator_to_array($body->querySelectorAll('figure[data-type="image"]')) as $figure) {
            $this->renderImage($doc, $figure);
        }

        foreach (iterator_to_array($body->querySelectorAll('img')) as $img) {
            $img->setAttribute('loading', 'lazy');
            $img->setAttribute('decoding', 'async');

            if (! $img->hasAttribute('alt')) {
                $img->setAttribute('alt', '');
            }
        }

        foreach (['gallery' => 'wiki-gallery', 'columns' => 'wiki-columns', 'column' => 'wiki-column', 'html' => 'wiki-html'] as $type => $class) {
            foreach (iterator_to_array($body->querySelectorAll("div[data-type=\"{$type}\"]")) as $block) {
                $block->setAttribute('class', $class);

                if ($type === 'columns') {
                    $block->setAttribute('data-count', (string) max(1, min(4, $block->children->length)));
                }
            }
        }

        foreach (iterator_to_array($body->querySelectorAll('aside[data-type="callout"]')) as $aside) {
            $aside->setAttribute('class', 'wiki-callout');
            $label = trim((string) $aside->getAttribute('data-label'));

            if ($label !== '') {
                $span = $doc->createElement('span');
                $span->setAttribute('class', 'wiki-callout-label');
                $span->textContent = $label;
                $aside->insertBefore($span, $aside->firstChild);
            }
        }

        foreach (iterator_to_array($body->querySelectorAll('table')) as $table) {
            $wrap = $doc->createElement('div');
            $wrap->setAttribute('class', 'wiki-table');
            $table->replaceWith($wrap);
            $wrap->appendChild($table);
        }

        $this->links($body);

        return ['html' => $body->innerHTML, 'toc' => $toc, 'facts' => $facts, 'cover' => $cover];
    }

    /**
     * A cover image as the very first block is the page's hero.
     *
     * @return array{src: string, alt: string, position: string|null}|null
     */
    private function cover(Element $body): ?array
    {
        $first = $body->firstElementChild;

        if ($first === null || strtolower($first->localName) !== 'div' || $first->getAttribute('data-type') !== 'cover') {
            return null;
        }

        $img = $first->querySelector('img');

        if ($img === null) {
            return null;
        }

        $cover = [
            'src' => (string) $img->getAttribute('src'),
            'alt' => (string) $img->getAttribute('alt'),
            'position' => $first->getAttribute('data-position'),
        ];
        $first->remove();

        return $cover;
    }

    /**
     * @return array{title: string|null, image: string|null, rows: list<array{label: string, value: string}>}
     */
    public function facts(Element $block): array
    {
        $rows = [];
        $label = null;

        foreach (iterator_to_array($block->querySelectorAll('dt, dd')) as $cell) {
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) $cell->textContent));

            if (strtolower($cell->localName) === 'dt') {
                $label = $text;
            } elseif ($label !== null) {
                $rows[] = ['label' => $label, 'value' => $text];
                $label = null;
            }
        }

        $title = trim((string) $block->getAttribute('data-title'));

        $image = (string) $block->getAttribute('data-image');

        return ['title' => $title === '' ? null : $title, 'image' => preg_match('#^(https?://|/)#i', $image) ? $image : null, 'rows' => $rows];
    }

    private function renderFacts(HTMLDocument $doc, Element $block): void
    {
        $facts = $this->facts($block);
        $section = $doc->createElement('section');
        $section->setAttribute('class', 'wiki-facts');
        $section->setAttribute('aria-label', $facts['title'] ?? 'Quick facts');

        if ($facts['title'] !== null) {
            $heading = $doc->createElement('p');
            $heading->setAttribute('class', 'wiki-facts-title');
            $heading->textContent = $facts['title'];
            $section->appendChild($heading);
        }

        if ($facts['image'] !== null) {
            $img = $doc->createElement('img');
            $img->setAttribute('src', $facts['image']);
            $img->setAttribute('alt', '');
            $section->appendChild($img);
        }

        $dl = $block->querySelector('dl');

        if ($dl !== null) {
            $section->appendChild($dl);
        }

        $block->replaceWith($section);
    }

    private function renderCover(HTMLDocument $doc, Element $block): void
    {
        $block->setAttribute('class', 'wiki-cover');
        $img = $block->querySelector('img');
        $position = $block->getAttribute('data-position');

        if ($img !== null && $position !== null && preg_match('/^\d{1,3}% \d{1,3}%$/', $position)) {
            $img->setAttribute('style', "object-position: {$position}");
        }
    }

    /**
     * YouTube, as in posts: nothing loads from YouTube until the reader
     * selects play, then the privacy-enhanced player.
     */
    private function renderEmbed(HTMLDocument $doc, Element $block): void
    {
        $id = (string) $block->getAttribute('data-id');

        if (! preg_match('/^[-\w]{11}$/', $id)) {
            $block->remove();

            return;
        }

        $box = $doc->createElement('div');
        $box->setAttribute('class', 'fa-video');
        $box->setAttribute('data-fa-youtube', $id);
        $button = $doc->createElement('button');
        $button->setAttribute('type', 'button');
        $button->setAttribute('class', 'fa-video-play');

        foreach (['fa-video-label' => 'Play video', 'fa-video-note' => 'Loads from YouTube'] as $class => $text) {
            $span = $doc->createElement('span');
            $span->setAttribute('class', $class);
            $span->textContent = $text;
            $button->appendChild($span);
        }

        $box->appendChild($button);
        $block->replaceWith($box);
    }

    /**
     * Unsplash photos always carry their credit line, linked as Unsplash asks.
     */
    private function renderImage(HTMLDocument $doc, Element $figure): void
    {
        $figure->setAttribute('class', 'wiki-image');
        $name = trim((string) $figure->getAttribute('data-unsplash-name'));

        if ($name === '') {
            return;
        }

        $user = (string) $figure->getAttribute('data-unsplash-user');
        $credit = $doc->createElement('span');
        $credit->setAttribute('class', 'wiki-credit');
        $credit->append('Photo by ');
        $credit->appendChild($this->link($doc, $user, $name));
        $credit->append(' on ');
        $credit->appendChild($this->link($doc, 'https://unsplash.com/?utm_source=the_first_age&utm_medium=referral', 'Unsplash'));

        $caption = $figure->querySelector('figcaption') ?? $figure->appendChild($doc->createElement('figcaption'));

        if (trim((string) $caption->textContent) !== '') {
            $caption->appendChild($doc->createElement('br'));
        }

        $caption->appendChild($credit);
    }

    private function link(HTMLDocument $doc, string $href, string $text): Element
    {
        $a = $doc->createElement('a');

        if (preg_match('#^https://unsplash\.com/#', $href)) {
            $a->setAttribute('href', $href);
            $a->setAttribute('rel', 'noopener');
        }

        $a->textContent = $text;

        return $a;
    }

    /**
     * Links to /wiki/{slug}: renamed pages and merged character pages lead
     * to where they are now; pages that don't exist are marked missing.
     * Links to other sites open with rel="noopener".
     */
    private function links(Element $body): void
    {
        $anchors = iterator_to_array($body->querySelectorAll('a[href]'));
        $slugs = [];

        foreach ($anchors as $a) {
            if (preg_match('~^/wiki/([^/?#]+)/?(?:[?#].*)?$~', (string) $a->getAttribute('href'), $m) && ! in_array($m[1], ['category', 'all', 'new'], true)) {
                $slugs[] = rawurldecode($m[1]);
            }
        }

        $targets = self::resolveSlugs($slugs);

        foreach ($anchors as $a) {
            $href = (string) $a->getAttribute('href');

            if (preg_match('~^/wiki/([^/?#]+)/?((?:[?#].*)?)$~', $href, $m) && ! in_array($m[1], ['category', 'all', 'new'], true)) {
                $target = $targets[rawurldecode($m[1])] ?? null;

                if ($target === null) {
                    $a->setAttribute('class', 'wiki-missing');
                    $a->setAttribute('title', 'This page doesn’t exist yet');
                } elseif ($target !== $href) {
                    $a->setAttribute('href', $target.($m[2] !== '' && str_starts_with($m[2], '#') ? $m[2] : ''));
                }
            } elseif (preg_match('#^https?://#i', $href)) {
                $a->setAttribute('rel', 'noopener');
            }
        }
    }

    /**
     * Where each wiki slug leads now: the page itself, a renamed page, a
     * character's profile, or null if nothing does.
     *
     * @param  list<string>  $slugs
     * @return array<string, string|null>
     */
    public static function resolveSlugs(array $slugs): array
    {
        $slugs = array_values(array_unique(array_map('strtolower', $slugs)));

        if ($slugs === []) {
            return [];
        }

        $found = array_fill_keys($slugs, null);

        foreach (array_chunk($slugs, 500) as $chunk) {
            foreach (WikiPage::query()->published()->whereIn('slug', $chunk)->pluck('slug') as $slug) {
                $found[(string) $slug] = '/wiki/'.$slug;
            }

            $redirects = DB::table('wiki_redirects')->whereIn('slug', $chunk)->get();
            $pages = WikiPage::query()->published()->whereIn('id', $redirects->pluck('wiki_page_id')->filter())->pluck('slug', 'id');
            $characters = Character::query()->publicProfiles()->whereIn('id', $redirects->pluck('character_id')->filter())->get(['id', 'first_name', 'last_name', 'name'])->keyBy('id');

            foreach ($redirects as $redirect) {
                if ($found[$redirect->slug] !== null) {
                    continue;
                }

                if ($redirect->character_id !== null && $characters->has($redirect->character_id)) {
                    $found[$redirect->slug] = $characters[$redirect->character_id]->url();
                } elseif ($redirect->wiki_page_id !== null && $pages->has($redirect->wiki_page_id)) {
                    $found[$redirect->slug] = '/wiki/'.$pages[$redirect->wiki_page_id];
                }
            }
        }

        return $found;
    }
}
