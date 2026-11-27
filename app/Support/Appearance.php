<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Works out the light/dark mode for a request.
 *
 * A signed-in member's own choice wins; then a visitor's cookie; then the
 * site-wide default. "system" means follow the device's setting.
 */
class Appearance
{
    /** Values a member or visitor can choose. */
    public const CHOICES = ['light', 'dark', 'system'];

    /** Values the site-wide default can take. */
    public const SITE_DEFAULTS = ['light', 'dark', 'system'];

    public const COOKIE = 'appearance';

    public function __construct(private SiteSettings $settings) {}

    /**
     * The member's or visitor's own choice, or null to use the site default.
     */
    public function preference(Request $request): ?string
    {
        $user = $request->user();

        if ($user instanceof User) {
            return in_array($user->appearance, self::CHOICES, true) ? $user->appearance : null;
        }

        $cookie = $request->cookie(self::COOKIE);

        return in_array($cookie, self::CHOICES, true) ? $cookie : null;
    }

    /**
     * The mode to render: 'light', 'dark' or 'system'.
     */
    public function mode(Request $request): string
    {
        return $this->preference($request) ?? $this->settings->defaultAppearance();
    }

    /**
     * @return array{mode: string, preference: string|null, siteDefault: string}
     */
    public function forPage(Request $request): array
    {
        return [
            'mode' => $this->mode($request),
            'preference' => $this->preference($request),
            'siteDefault' => $this->settings->defaultAppearance(),
        ];
    }
}
