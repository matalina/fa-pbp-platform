<?php

namespace App\Formatting;

use App\Mentions\Mentions;
use App\Models\Character;
use App\Models\Post;
use App\Support\CssColour;
use Illuminate\Support\Collection;

/**
 * Renders posts (and signatures) to HTML: s9e renders the stored XML,
 * then the character tags get each character's light and dark speech
 * colours as CSS variables, so the page shows whichever matches the
 * reader's mode, and [attachment] tags get their file.
 */
class PostFormatter
{
    /** @var array<string, string> */
    private array $signatureCache = [];

    public function __construct(
        private Formatter $formatter,
        private AttachmentRenderer $attachments,
    ) {}

    /**
     * The XML to store for a post's text.
     */
    public function parse(string $text, string $format): string
    {
        CharacterTags::flush();

        return $this->formatter->parse($text, $format === Post::FORMAT_MYBB ? 'mybb' : 'mixed');
    }

    /**
     * @param  iterable<Post>  $posts
     * @return array<int, string> post id => HTML
     */
    public function renderPosts(iterable $posts): array
    {
        $raw = [];
        $posters = [];
        $names = [];

        foreach ($posts as $post) {
            if ($post->parsed === null) {
                $post->parsed = $this->parse($post->message, $post->format);
                $post->saveQuietly();
            }

            $raw[$post->id] = $this->formatter->render($post->parsed);
            $posters[$post->id] = $post->character_id;
            $names[$post->id] = $post->character->name ?? $post->user->name ?? null;
        }

        return $this->finish($raw, $posters, $names);
    }

    /**
     * A signature (or any text not stored as a post) in the MyBB flavour.
     */
    public function renderText(string $text, ?int $posterCharacterId, ?string $posterName = null): string
    {
        $key = md5($text);
        $raw = $this->signatureCache[$key] ??= $this->formatter->render($this->parse($text, Post::FORMAT_MYBB));

        return $this->finish([0 => $raw], [0 => $posterCharacterId], [0 => $posterName])[0];
    }

    /**
     * @param  array<int, string>  $raw  key => HTML
     * @param  array<int, int|null>  $posters  key => character posted as
     * @param  array<int, string|null>  $names  key => name posted as
     * @return array<int, string>
     */
    public function finish(array $raw, array $posters, array $names = []): array
    {
        $ids = array_filter($posters);
        $this->attachments->prime($raw);

        foreach ($raw as $html) {
            if (preg_match_all('/data-fa-char="(\d+)"/', $html, $matches)) {
                $ids = [...$ids, ...array_map('intval', $matches[1])];
            }
        }

        /** @var Collection<int, Character> $characters */
        $characters = Character::query()->whereIn('id', array_unique(array_filter($ids)))
            ->get(['id', 'first_name', 'last_name', 'name', 'speech_color_light', 'speech_color_dark'])
            ->keyBy('id');

        $out = [];

        foreach ($raw as $key => $html) {
            $poster = $posters[$key] ?? null;
            $html = (string) preg_replace_callback(
                '/(<span class="(fa-ct [^"]*|fa-scroll-who)" data-fa-char=")(\d*)("[^>]*)>(<\/span>)?/',
                function (array $m) use ($characters, $poster, $names, $key) {
                    $id = $m[3] === '' ? $poster : (int) $m[3];
                    $character = $id ? $characters->get($id) : null;
                    $style = $this->style($character, $m[2] === 'fa-scroll-who');
                    $tag = $m[1].($id ?? '').$m[4].$style.'>';

                    // An empty [scroll] name: the character's name (or the account's).
                    if ($m[2] === 'fa-scroll-who' && ($m[5] ?? '') !== '') {
                        preg_match('/data-fa-who="([^"]*)"/', $m[4], $who);
                        $name = $character !== null ? e($character->name) : ($m[3] === '' ? e($names[$key] ?? '') : ($who[1] ?? ''));
                        $tag .= $name.'</span>';
                    } elseif (($m[5] ?? '') !== '') {
                        $tag .= '</span>';
                    }

                    return $tag;
                },
                $html,
            );

            $out[$key] = $this->attachments->fill($html);
        }

        return $this->mentions($out);
    }

    /**
     * @mentions show the current name of the account or character, linked;
     * one that is no longer public (or a deleted member) shows unlinked.
     *
     * @param  array<int, string>  $html
     * @return array<int, string>
     */
    private function mentions(array $html): array
    {
        $pattern = '#<a class="fa-mention" href="[^"]*" data-fa-mention="([ac]\d+)">(.*?)</a>#s';
        $keys = [];

        foreach ($html as $piece) {
            if (preg_match_all($pattern, $piece, $matches)) {
                $keys = [...$keys, ...$matches[1]];
            }
        }

        if ($keys === []) {
            return $html;
        }

        $shown = app(Mentions::class)->display(array_values(array_unique($keys)));

        return array_map(fn (string $piece) => (string) preg_replace_callback($pattern, function (array $m) use ($shown) {
            $who = $shown[$m[1]] ?? null;

            if ($who === null || $who['url'] === '') {
                return '<span class="fa-mention">'.($who !== null ? '@'.e($who['name']) : $m[2]).'</span>';
            }

            return '<a class="fa-mention" href="'.e($who['url']).'" data-fa-mention="'.$m[1].'">@'.e($who['name']).'</a>';
        }, $piece), $html);
    }

    private function style(?Character $character, bool $darkOnly): string
    {
        if ($character === null) {
            return '';
        }

        $vars = [];
        // The main colour serves both modes unless a light-mode one is set.
        $dark = CssColour::normalise($character->speech_color_dark);
        $light = CssColour::normalise($character->speech_color_light) ?? $dark;

        if (! $darkOnly && $light !== null) {
            $vars[] = '--fa-cl:'.$light;
        }

        if ($dark !== null) {
            $vars[] = '--fa-cd:'.$dark;
        }

        return $vars === [] ? '' : ' style="'.e(implode(';', $vars)).'"';
    }
}
