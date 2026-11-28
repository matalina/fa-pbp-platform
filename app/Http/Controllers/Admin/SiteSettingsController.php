<?php

namespace App\Http\Controllers\Admin;

use App\Forums\ForumAccess;
use App\Http\Controllers\Controller;
use App\Models\Forum;
use App\Moderation\ModerationLog;
use App\Support\Appearance;
use App\Support\SiteSettings;
use App\Support\Timezones;
use App\Wiki\Unsplash;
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
    public function edit(SiteSettings $settings, Unsplash $unsplash, ForumAccess $forums): Response
    {
        return Inertia::render('admin/Settings', [
            'settings' => [
                'game_year' => $settings->gameYear(),
                'appearance' => $settings->defaultAppearance(),
                'timezone' => $settings->defaultTimezone(),
                'unsplash_enabled' => (bool) $settings->get(Unsplash::SETTING, false),
                'current_events_forum' => $settings->currentEventsForumId(),
            ],
            // Forums that hold threads, for the home page's In Game Current Events.
            'forums' => $forums->all()->reject(fn (Forum $f) => $f->isCategory())
                ->map(fn (Forum $f) => ['id' => $f->id, 'name' => $f->name])->values()->all(),
            'yearRange' => [SiteSettings::MIN_GAME_YEAR, SiteSettings::MAX_GAME_YEAR],
            'timezones' => Timezones::grouped(),
            'unsplashHasKey' => $unsplash->hasKey(),
        ]);
    }

    public function update(Request $request, SiteSettings $settings, ModerationLog $log): RedirectResponse
    {
        $before = [
            'game_year' => $settings->gameYear(),
            'appearance' => $settings->defaultAppearance(),
            'timezone' => $settings->defaultTimezone(),
            'unsplash_enabled' => (bool) $settings->get(Unsplash::SETTING, false),
            'current_events_forum' => $settings->currentEventsForumId(),
        ];

        $validated = $request->validate([
            'game_year' => ['required', 'integer', 'between:'.SiteSettings::MIN_GAME_YEAR.','.SiteSettings::MAX_GAME_YEAR],
            'appearance' => ['required', Rule::in(Appearance::SITE_DEFAULTS)],
            'timezone' => ['required', 'timezone:all'],
            'unsplash_enabled' => ['nullable', 'boolean'],
            'current_events_forum' => ['nullable', 'integer', Rule::exists('forums', 'id')],
        ], [], ['game_year' => 'in-game year', 'current_events_forum' => 'Current Events forum']);

        if (isset($validated['current_events_forum'])) {
            $settings->set('current_events_forum', (int) $validated['current_events_forum']);
        }

        $settings->set('game_year', (int) $validated['game_year']);
        $settings->set('appearance', $validated['appearance']);
        $settings->set('timezone', $validated['timezone']);
        $settings->set(Unsplash::SETTING, (bool) ($validated['unsplash_enabled'] ?? false));

        $after = [
            'game_year' => $settings->gameYear(),
            'appearance' => $settings->defaultAppearance(),
            'timezone' => $settings->defaultTimezone(),
            'unsplash_enabled' => (bool) $settings->get(Unsplash::SETTING, false),
            'current_events_forum' => $settings->currentEventsForumId(),
        ];
        $changed = array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)));

        if ($changed !== []) {
            $log->record($request->user(), 'settings.update', null, null, [
                'changed' => array_combine($changed, array_map(fn (string $k) => ['from' => $before[$k], 'to' => $after[$k]], $changed)),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Site settings saved.']);

        return to_route('admin.settings');
    }
}
