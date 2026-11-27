<?php

namespace App\Http\Middleware;

use App\Forums\ReadTracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MyBB-style visits, for "New posts since your last visit": a visit ends
 * after 15 minutes without activity, and the next request starts a new
 * one whose "last visit" is when the previous one ended. Writes at most
 * once a minute per member.
 */
class TrackVisit
{
    public const VISIT_GAP_MINUTES = 15;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null) {
            $now = now();
            // A time in the future (a clock or time-zone mix-up) counts as never.
            $active = $user->last_active_at?->lessThanOrEqualTo($now) ? $user->last_active_at : null;

            if ($active === null || $active->lessThan($now->copy()->subMinute())) {
                $updates = ['last_active_at' => $now];

                if ($active === null || $active->lessThan($now->copy()->subMinutes(self::VISIT_GAP_MINUTES))) {
                    // First visit: since everything was last marked read, or the account was made.
                    $updates['last_visit_at'] = $active ?? app(ReadTracker::class)->baseline($user);
                }

                $user->forceFill($updates)->saveQuietly();
            }
        }

        return $next($request);
    }
}
