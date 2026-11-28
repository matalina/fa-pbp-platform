<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Site-wide settings staff can change at runtime (default mode, default
 * time zone and so on). Values are stored in site_settings as JSON and
 * fall back to config('fa.defaults.*').
 */
class SiteSettings
{
    private const CACHE_KEY = 'site-settings';

    public const MIN_GAME_YEAR = 1900;

    public const MAX_GAME_YEAR = 3000;

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $values = $this->all();

        if (array_key_exists($key, $values)) {
            return $values[$key];
        }

        return config("fa.defaults.{$key}", $default);
    }

    public function set(string $key, mixed $value): void
    {
        DB::table('site_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => json_encode($value), 'updated_at' => now()],
        );

        $this->forget();
    }

    public function forget(): void
    {
        $this->values = null;
        Cache::forget(self::CACHE_KEY);
    }

    public function defaultAppearance(): string
    {
        $value = $this->get('appearance');

        return in_array($value, Appearance::SITE_DEFAULTS, true) ? $value : 'dark';
    }

    /**
     * The in-game year (2047 at launch).
     */
    public function gameYear(): int
    {
        $value = $this->get('game_year');
        $year = filter_var($value, FILTER_VALIDATE_INT);

        return $year !== false && $year >= self::MIN_GAME_YEAR && $year <= self::MAX_GAME_YEAR
            ? $year
            : (int) config('fa.defaults.game_year', 2047);
    }

    /**
     * The forum whose newest threads are the home page's In Game Current
     * Events (the imported MyBB "Current Events" forum at launch).
     */
    public function currentEventsForumId(): int
    {
        $value = filter_var($this->get('current_events_forum'), FILTER_VALIDATE_INT);

        return $value !== false && $value > 0 ? $value : (int) config('fa.defaults.current_events_forum', 9);
    }

    public function defaultTimezone(): string
    {
        $value = $this->get('timezone');

        return is_string($value) && in_array($value, timezone_identifiers_list(), true) ? $value : 'UTC';
    }

    /**
     * @return array<string, mixed>
     */
    private function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        return $this->values = Cache::rememberForever(self::CACHE_KEY, function (): array {
            if (! Schema::hasTable('site_settings')) {
                return [];
            }

            return DB::table('site_settings')->pluck('value', 'key')
                ->map(fn (?string $value) => json_decode((string) $value, true))
                ->all();
        });
    }
}
