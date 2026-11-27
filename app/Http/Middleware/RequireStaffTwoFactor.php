<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor login is required for staff: staff tools stay closed until
 * the login has confirmed two-factor authentication.
 */
class RequireStaffTwoFactor
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isStaff() && $user->two_factor_confirmed_at === null) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'Staff tools need two-factor login. Turn it on here first.',
            ]);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
