<?php

namespace App\Wiki;

use App\Support\SiteSettings;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The image picker's Unsplash tab. Off until there is an app key in the
 * server's private settings (UNSPLASH_ACCESS_KEY) and an admin turns it
 * on. Following Unsplash's API rules, photos are shown straight from
 * Unsplash's servers, Unsplash is told when one is used, and every photo
 * carries a "Photo by … on Unsplash" credit. The key never reaches the
 * browser: searches go through this server.
 */
class Unsplash
{
    public const SETTING = 'unsplash_enabled';

    private const API = 'https://api.unsplash.com';

    private const UTM = 'utm_source=the_first_age&utm_medium=referral';

    public function __construct(private SiteSettings $settings) {}

    public function hasKey(): bool
    {
        return trim((string) config('services.unsplash.access_key')) !== '';
    }

    public function enabled(): bool
    {
        return $this->hasKey() && (bool) $this->settings->get(self::SETTING, false);
    }

    /**
     * @return array{results: list<array<string, mixed>>, pages: int}
     */
    public function search(string $query, int $page = 1): array
    {
        $response = Http::withHeaders(['Authorization' => 'Client-ID '.config('services.unsplash.access_key'), 'Accept-Version' => 'v1'])
            ->timeout(8)
            ->get(self::API.'/search/photos', ['query' => $query, 'page' => max(1, $page), 'per_page' => 24, 'content_filter' => 'high']);

        if (! $response->successful()) {
            return ['results' => [], 'pages' => 0];
        }

        $results = [];

        foreach ((array) $response->json('results', []) as $photo) {
            if (! is_array($photo) || ! isset($photo['urls']['regular'], $photo['user']['name'])) {
                continue;
            }

            $results[] = [
                'id' => (string) $photo['id'],
                'thumb' => (string) ($photo['urls']['small'] ?? $photo['urls']['thumb'] ?? $photo['urls']['regular']),
                'src' => (string) $photo['urls']['regular'],
                'alt' => (string) ($photo['alt_description'] ?? $photo['description'] ?? ''),
                'width' => (int) ($photo['width'] ?? 0),
                'height' => (int) ($photo['height'] ?? 0),
                'name' => (string) $photo['user']['name'],
                'userUrl' => self::withUtm((string) ($photo['user']['links']['html'] ?? 'https://unsplash.com')),
                'photoUrl' => self::withUtm((string) ($photo['links']['html'] ?? 'https://unsplash.com')),
                'download' => (string) ($photo['links']['download_location'] ?? ''),
            ];
        }

        return ['results' => $results, 'pages' => (int) $response->json('total_pages', 0)];
    }

    /**
     * Tells Unsplash a photo was used (their "download" event).
     */
    public function track(string $downloadLocation): bool
    {
        if (! preg_match('#^https://api\.unsplash\.com/photos/[\w-]+/download#', $downloadLocation)) {
            return false;
        }

        try {
            return Http::withHeaders(['Authorization' => 'Client-ID '.config('services.unsplash.access_key')])
                ->timeout(8)->get($downloadLocation)->successful();
        } catch (Throwable) {
            return false;
        }
    }

    public static function withUtm(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').self::UTM;
    }
}
