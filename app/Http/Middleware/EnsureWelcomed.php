<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Existing members coming back from the old forum see the Welcome back
 * page until they've given a birthdate and agreed to the Rules and Terms,
 * the two steps that can't be skipped. Everything else on it can wait.
 */
class EnsureWelcomed
{
    /** Routes that stay open meanwhile (the page itself, the Rules and Terms, signing out…). */
    private const OPEN = [
        'welcome.*', 'logout', 'rules', 'terms', 'privacy', 'credits', 'appearance.update',
        'verification.*', 'password.*', 'two-factor.*', 'user-password.*', 'security.*',
        'profile.destroy', 'forums.preview', 'forums.characters.colours', 'uploads.*', 'files.show',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user instanceof User
            && $request->isMethod('GET')
            && ! $request->expectsJson()
            && $user->needsWelcome()
            && ! $user->hasRequiredWelcome()
            && ! $request->routeIs(...self::OPEN)
        ) {
            return redirect()->route('welcome.show');
        }

        return $next($request);
    }
}
