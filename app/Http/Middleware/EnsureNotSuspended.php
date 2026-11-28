<?php

namespace App\Http\Middleware;

use App\Moderation\Suspensions;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops a suspended member posting, chatting or sending messages:
 * `not-suspended:posting`, `not-suspended:chat` or `not-suspended:messages`.
 */
class EnsureNotSuspended
{
    public function __construct(private Suspensions $suspensions) {}

    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $user = $request->user();
        $suspension = $this->suspensions->blocking($user, $scope);

        if ($suspension === null) {
            return $next($request);
        }

        $message = $this->suspensions->message($suspension, $scope, $user?->timezone);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message], 403);
        }

        if ($request->isMethod('GET')) {
            abort(403, $message);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }
}
