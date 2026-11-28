<?php

namespace App\Http\Controllers;

use App\Online\OnlineList;
use App\Online\OnlineTracker;
use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who's online (signed-in members), invisible mode, and the staff list
 * of search-engine bots.
 */
class OnlineController extends Controller
{
    public function index(Request $request, OnlineList $online): Response
    {
        return Inertia::render('online/Index', $online->full($request->user()));
    }

    public function visibility(Request $request): RedirectResponse
    {
        $data = $request->validate(['hide_online' => ['required', 'boolean']]);
        $user = $request->user();
        $user->forceFill(['hide_online' => (bool) $data['hide_online']])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => $user->hide_online
            ? 'You’re hidden from Who’s online (staff still see you).'
            : 'You’re shown on Who’s online.']);

        return back();
    }

    public function bots(OnlineTracker $tracker): Response
    {
        return Inertia::render('staff/Bots', [
            'bots' => collect($tracker->bots())->map(fn (array $bot) => "{$bot['name']} | {$bot['match']}")->implode("\n"),
        ]);
    }

    public function updateBots(Request $request, SiteSettings $settings): RedirectResponse
    {
        $data = $request->validate(['bots' => ['nullable', 'string', 'max:10000']]);
        $bots = [];

        foreach (preg_split('/\R/', (string) ($data['bots'] ?? '')) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line, 2));

            if ($parts[0] === '') {
                continue;
            }

            $match = mb_strtolower($parts[1] ?? $parts[0]);
            $bots[] = ['name' => mb_substr($parts[0], 0, 60), 'match' => mb_substr($match, 0, 100)];
        }

        $settings->set('online_bots', $bots);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bot list saved.']);

        return to_route('staff.bots');
    }
}
