<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The member's forum settings: "subscribe to threads I post in" (off
 * until they turn it on).
 */
class ForumSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Forums', [
            'subscribeOnPost' => (bool) $request->user()->subscribe_on_post,
            'hideOnline' => (bool) $request->user()->hide_online,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['subscribe_on_post' => ['required', 'boolean']]);

        $request->user()->forceFill(['subscribe_on_post' => (bool) $data['subscribe_on_post']])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Forum settings saved.']);

        return to_route('forum-settings.edit');
    }
}
