<?php

use App\Http\Middleware\EnsureAccountApproved;
use App\Http\Middleware\EnsureNotBanned;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsureWelcomed;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreviewMode;
use App\Http\Middleware\RequireStaffTwoFactor;
use App\Http\Middleware\TrackOnline;
use App\Http\Middleware\TrackVisit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'approved' => EnsureAccountApproved::class,
            'staff.2fa' => RequireStaffTwoFactor::class,
            'not-suspended' => EnsureNotSuspended::class,
        ]);

        $middleware->web(append: [
            PreviewMode::class,
            EnsureNotBanned::class,
            HandleAppearance::class,
            TrackVisit::class,
            TrackOnline::class,
            EnsureWelcomed::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
