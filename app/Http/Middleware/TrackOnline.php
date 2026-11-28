<?php

namespace App\Http\Middleware;

use App\Online\OnlineTracker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who's online: notes the page each member, guest or bot is viewing.
 * Only full page views count (not background requests), and the write
 * happens after the response has been sent.
 */
class TrackOnline
{
    public function __construct(private OnlineTracker $tracker) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return;
        }

        $page = $response->headers->get('X-Inertia') === 'true'
            || str_contains((string) $response->headers->get('Content-Type'), 'text/html');

        if ($page) {
            $this->tracker->record($request);
        }
    }
}
