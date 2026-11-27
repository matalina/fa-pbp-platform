<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards anything public a member does (posting, messaging, chatting,
 * submitting a character). Logins waiting for staff approval are stopped.
 */
class EnsureAccountApproved
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isApproved()) {
            abort(403, 'Your account is waiting for staff approval.');
        }

        return $next($request);
    }
}
