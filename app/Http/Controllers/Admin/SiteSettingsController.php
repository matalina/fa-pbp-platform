<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Appearance;
use App\Support\SiteSettings;
use App\Support\Timezones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Site-wide settings for admins: the in-game year, and the light/dark
 * mode and time zone used for visitors and members who haven't picked one.
 */
class SiteSettingsController extends Controller
{
    public function edit(SiteSettings $settings): Response
    {
        return Inertia::render('admin/Settings', [
            'settings' => [
                'game_year' => $settings->gameYear(),
                'appearance' => $settings->defaultAppearance(),
                'timezone' => $settings->defaultTimezone(),
            ],
            'yearRange' => [SiteSettings::MIN_GAME_YEAR, SiteSettings::MAX_GAME_YEAR],
            'timezones' => Timezones::grouped(),
        ]);
    }

    public function update(Request $request, SiteSettings $settings): RedirectResponse
    {
        $validated = $request->validate([
            'game_year' => ['required', 'integer', 'between:'.SiteSettings::MIN_GAME_YEAR.','.SiteSettings::MAX_GAME_YEAR],
            'appearance' => ['required', Rule::in(Appearance::SITE_DEFAULTS)],
            'timezone' => ['required', 'timezone:all'],
        ], [], ['game_year' => 'in-game year']);

        $settings->set('game_year', (int) $validated['game_year']);
        $settings->set('appearance', $validated['appearance']);
        $settings->set('timezone', $validated['timezone']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Site settings saved.']);

        return to_route('admin.settings');
    }
}
