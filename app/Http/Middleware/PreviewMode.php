<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Preview mode (config fa.preview): sign-ups are closed, since members
 * log in with their forum logins and anything made here is thrown away at
 * launch, and nothing is indexed by search engines.
 */
class PreviewMode
{
    public const NO_SIGNUPS = 'This is a preview of the new site, so sign-ups are closed. Log in with your current forum name and password.';

    public static function on(): bool
    {
        return (bool) config('fa.preview.enabled');
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::on()) {
            return $next($request);
        }

        if ($request->is('register')) {
            return redirect('/login')->with('status', self::NO_SIGNUPS);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
