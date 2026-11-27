<?php

namespace App\Http\Controllers;

use App\Support\Appearance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

class AppearanceController extends Controller
{
    /**
     * Save a light/dark choice: on the member's account when signed in, in a
     * cookie for visitors. 'default' clears the choice so the site default applies.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'appearance' => ['required', 'string', Rule::in([...Appearance::CHOICES, 'default'])],
        ]);

        $choice = $validated['appearance'] === 'default' ? null : $validated['appearance'];

        if ($user = $request->user()) {
            $user->forceFill(['appearance' => $choice])->save();
            Cookie::queue(Cookie::forget(Appearance::COOKIE));
        } elseif ($choice === null) {
            Cookie::queue(Cookie::forget(Appearance::COOKIE));
        } else {
            Cookie::queue(Appearance::COOKIE, $choice, 60 * 24 * 365);
        }

        return back();
    }
}
