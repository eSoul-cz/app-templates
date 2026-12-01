<?php

declare(strict_types=1);

use App\Infrastructure\Http\Middleware\EnsurePasswordIsChanged;
use App\Infrastructure\Http\Middleware\HandleInertiaRequests;
use App\Infrastructure\Http\Middleware\PreventCachingForAuthenticatedPages;
use App\Infrastructure\Http\Middleware\TrustProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies as FrameworkTrustProxies;
use Illuminate\Http\Request;
use Inertia\Middleware\EncryptHistory;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    // Console commands live in the Infrastructure layer, not in app/Console/Commands.
    ->withCommands([__DIR__ . '/../app/Infrastructure/Console/Commands'])
    ->withMiddleware(function (Middleware $middleware): void {
        // Forwarded headers are trusted only from the TRUSTED_PROXIES setting (empty trusts nobody).
        $middleware->replace(FrameworkTrustProxies::class, TrustProxies::class);

        // A session ends when the password of its account changes (a change or a reset signs the other devices out).
        $middleware->authenticateSessions();

        $middleware->web(append: [
            // @esoul-slot web-middleware
            HandleInertiaRequests::class,
            // Caps the preload `Link` headers of a page: a safety net against oversized FastCGI response headers, not a budget.
            AddLinkHeadersForPreloadedAssets::using(limit: 25),
            // The sign-in (laravel/auth-inertia): a user who must choose a password reaches nothing else, and the pages of a signed-in user are not cached.
            // The browser history of every page is encrypted, so `Inertia::clearHistory()` at the sign-out makes it unreadable (it needs HTTPS or localhost).
            EncryptHistory::class,
            EnsurePasswordIsChanged::class,
            PreventCachingForAuthenticatedPages::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
