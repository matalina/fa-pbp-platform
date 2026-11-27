<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Every date and time on the site shows in the reader's time zone: their
 * own setting, or the site default for visitors and members without one.
 */
class Timezones
{
    public function __construct(private SiteSettings $settings) {}

    public static function isValid(?string $timezone): bool
    {
        return is_string($timezone) && in_array($timezone, timezone_identifiers_list(), true);
    }

    public function for(?User $user): string
    {
        return $user && self::isValid($user->timezone) ? $user->timezone : $this->settings->defaultTimezone();
    }

    public function localise(DateTimeInterface $moment, ?User $user): CarbonInterface
    {
        return Carbon::instance($moment)->setTimezone($this->for($user));
    }

    /**
     * Zones grouped by region for a picker, e.g. ['Europe' => ['Europe/Moscow', ...]].
     *
     * @return array<string, list<string>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (timezone_identifiers_list() as $zone) {
            $region = str_contains($zone, '/') ? (string) strstr($zone, '/', true) : 'Other';
            $groups[$region][] = $zone;
        }

        return $groups;
    }
}
