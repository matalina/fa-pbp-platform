<?php

namespace App\Import\MyBB;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rewrites links inside imported posts. After three or four moves, posts
 * link to old server addresses, earlier domains and MyBB and WordPress URL
 * styles; every link it recognises becomes the matching new page (as a
 * site-relative address, so it works on any domain), and the rest are
 * listed for staff.
 */
class LinkRewriter
{
    /** A URL in text, stopping at BBCode brackets, quotes and spaces. */
    private const URL = '~\bhttps?://[^\s\[\]"\'<>]+~i';

    /** @var array<string, true> */
    private array $ownHosts;

    /** @var array<string, true> */
    private array $oldForumHosts;

    /** @var array<string, array{count: int, examples: list<int>}> pattern => where */
    public array $unmapped = [];

    /** @var array<string, int> */
    public array $counts = [];

    /**
     * @param  list<string>  $ownHosts  hosts the site has lived on
     * @param  list<string>  $oldForumHosts  hosts of forums before MyBB (nothing maps there)
     */
    public function __construct(array $ownHosts, array $oldForumHosts = [])
    {
        $this->ownHosts = array_fill_keys(array_map('strtolower', $ownHosts), true);
        $this->oldForumHosts = array_fill_keys(array_map('strtolower', $oldForumHosts), true);
    }

    /**
     * Rewrites every URL in a post. $images maps image addresses that were
     * downloaded to their new local address.
     *
     * @param  array<string, string>  $images
     */
    public function rewrite(string $text, int $pid, array $images = []): string
    {
        return (string) preg_replace_callback(self::URL, function (array $m) use ($pid, $images) {
            [$url, $trail] = $this->splitTrailing($m[0]);

            if (isset($images[$url])) {
                $this->count('images_localised');

                return $images[$url].$trail;
            }

            $new = $this->map($url, $pid);

            return ($new ?? $url).$trail;
        }, $text);
    }

    /**
     * The new address for an old one, or null to leave it as it is.
     */
    public function map(string $url, int $pid = 0): ?string
    {
        $parts = parse_url(html_entity_decode($url));
        $host = strtolower($parts['host'] ?? '');

        if (isset($this->oldForumHosts[$host])) {
            $this->unmapped('old forum (before MyBB): '.$host.$this->shape($parts['path'] ?? ''), $pid);

            return null;
        }

        if (! isset($this->ownHosts[$host])) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        parse_str($parts['query'] ?? '', $query);
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        $new = $this->mapPath($host, $path, $query, $fragment);

        if ($new === false) {
            // WordPress media: the wiki import brings them home; until it has, they stay.
            $local = self::wordpressMedia('https://thefirstage.org'.$path);

            if ($local !== null) {
                $this->count('wordpress_media_localised');

                return $local;
            }

            $this->count('wordpress_media_left');

            return null;
        }

        if ($new === null) {
            $this->unmapped('our old address, unknown page: '.$host.$this->shape($path), $pid);

            return null;
        }

        $this->count('links_rewritten');

        return $new;
    }

    /**
     * @param  array<int|string, mixed>  $query
     * @return string|false|null new address, false to leave alone on purpose, null if unknown
     */
    private function mapPath(string $host, string $path, array $query, string $fragment): string|false|null
    {
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        $forumHost = str_starts_with($host, 'forums.');
        $forumPath = $forumHost ? $path : (preg_match('#^/forums?(/.*)?$#i', $path, $m) ? ($m[1] ?? '/') : null);
        $int = fn (string $key) => isset($query[$key]) && is_scalar($query[$key]) && ctype_digit((string) $query[$key]) ? (int) $query[$key] : null;

        if ($forumPath !== null) {
            $p = $forumPath === '' ? '/' : $forumPath;

            return match (true) {
                (bool) preg_match('#^/thread-(\d+)-post-(\d+)\.html$#i', $p, $m) => "/forums/p/{$m[2]}",
                (bool) preg_match('#^/thread-(\d+)-page-(\d+)\.html$#i', $p, $m) => "/forums/t/{$m[1]}".((int) $m[2] > 1 ? "?page={$m[2]}" : ''),
                (bool) preg_match('#^/thread-(\d+)-lastpost\.html$#i', $p, $m) => "/forums/t/{$m[1]}/last",
                (bool) preg_match('#^/thread-(\d+)-newpost\.html$#i', $p, $m) => "/forums/t/{$m[1]}/new",
                (bool) preg_match('#^/thread-(\d+)\.html$#i', $p, $m) => "/forums/t/{$m[1]}".$this->pidFragment($fragment),
                (bool) preg_match('#^/post-(\d+)\.html$#i', $p, $m) => "/forums/p/{$m[1]}",
                (bool) preg_match('#^/forum-(\d+)(?:-page-\d+)?\.html$#i', $p, $m) => "/forums/{$m[1]}",
                (bool) preg_match('#^/(?:user|member)-(\d+)\.html$#i', $p, $m) => "/characters/{$m[1]}",
                (bool) preg_match('#^/showthread\.php$#i', $p) && $int('pid') !== null => '/forums/p/'.$int('pid'),
                (bool) preg_match('#^/showthread\.php$#i', $p) && $int('tid') !== null => '/forums/t/'.$int('tid').(($int('page') ?? 1) > 1 ? '?page='.$int('page') : '').$this->pidFragment($fragment),
                (bool) preg_match('#^/forumdisplay\.php$#i', $p) && $int('fid') !== null => '/forums/'.$int('fid'),
                (bool) preg_match('#^/member\.php$#i', $p) && $int('uid') !== null => '/characters/'.$int('uid'),
                (bool) preg_match('#^/attachment\.php$#i', $p) && $int('aid') !== null => '/files/'.$int('aid'),
                (bool) preg_match('#^/(?:index\.php)?$#i', $p) => '/forums',
                default => null,
            };
        }

        return match (true) {
            (bool) preg_match('#^/wp-content/uploads/#i', $path) => false,
            // The MediaWiki wiki before WordPress: /index.php/Page_Name.
            (bool) preg_match('~^/index\.php/([^/?#]+)$~i', $path, $m) => '/wiki/'.(Str::slug(str_replace('_', ' ', rawurldecode($m[1]))) ?: ''),
            (bool) preg_match('#^/index\.php$#i', $path) && isset($query['title']) && is_string($query['title']) => '/wiki/'.Str::slug(str_replace('_', ' ', $query['title'])),
            (bool) preg_match('#^/wiki/?$#i', $path) => '/wiki',
            (bool) preg_match('#^/wiki/([\w%-]+)/?$#iu', $path, $m) => '/wiki/'.strtolower($m[1]),
            $path === '/' || $path === '' => '/',
            default => null,
        };
    }

    /** @var array<string, string|null> */
    private static array $media = [];

    /**
     * The local copy of a WordPress media file, if the wiki import fetched it.
     */
    public static function wordpressMedia(string $url): ?string
    {
        if (! array_key_exists($url, self::$media)) {
            $uploadId = DB::table('import_fetches')->where('url_hash', sha1($url))->where('status', 'ok')->value('upload_id');
            $path = $uploadId ? DB::table('uploads')->where('id', $uploadId)->value('path') : null;
            self::$media[$url] = $path ? '/storage/'.ltrim((string) $path, '/') : null;
        }

        return self::$media[$url];
    }

    private function pidFragment(string $fragment): string
    {
        return preg_match('/^#pid\d+$/', $fragment) ? $fragment : '';
    }

    /**
     * A URL without the punctuation that ends the sentence around it.
     *
     * @return array{0: string, 1: string}
     */
    private function splitTrailing(string $url): array
    {
        if (preg_match('/^(.*?)([.,;:!?)]+)$/', $url, $m) && ! (str_ends_with($m[2], ')') && str_contains($m[1], '('))) {
            return [$m[1], $m[2]];
        }

        return [$url, ''];
    }

    /**
     * A path with numbers replaced by N, so similar links group together.
     */
    private function shape(string $path): string
    {
        return (string) preg_replace('/\d+/', 'N', $path);
    }

    private function unmapped(string $pattern, int $pid): void
    {
        $this->unmapped[$pattern] ??= ['count' => 0, 'examples' => []];
        $this->unmapped[$pattern]['count']++;

        if ($pid > 0 && count($this->unmapped[$pattern]['examples']) < 5 && ! in_array($pid, $this->unmapped[$pattern]['examples'], true)) {
            $this->unmapped[$pattern]['examples'][] = $pid;
        }

        $this->count('links_unmapped');
    }

    private function count(string $key): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;
    }
}
