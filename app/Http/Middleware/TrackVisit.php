<?php

namespace App\Http\Middleware;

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
            $active = $user->last_active_at;
            $now = now();

            if ($active === null || $active->lessThan($now->copy()->subMinute())) {
                $updates = ['last_active_at' => $now];

                if ($active === null || $active->lessThan($now->copy()->subMinutes(self::VISIT_GAP_MINUTES))) {
                    $updates['last_visit_at'] = $active ?? $user->forums_read_at ?? $user->created_at ?? $now;
                }

                $user->forceFill($updates)->saveQuietly();
            }
        }

        return $next($request);
    }
}
