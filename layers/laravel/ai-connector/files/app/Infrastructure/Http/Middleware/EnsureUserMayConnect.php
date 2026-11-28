<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * An assistant never has more rights than the user behind it: whoever the gate (config ai-connector.gate) refuses may not approve a
 * connection, and a token of a user who lost the gate stops working at once. A guest passes (the approval
 * screen sends guests to the login first); routes that need a user put an `auth` middleware before this one.
 */
final class EnsureUserMayConnect
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        // The consent screen has no `auth` middleware (a guest is sent to the login), so the panel's session guard is set
        // here; the MCP route has already resolved the user of the token guard.
        $guard = $request->routeIs('passport.authorizations.*') ? config()->string('ai-connector.guard') : null;

        if ($guard !== null) {
            auth()->shouldUse($guard);
        }

        $user = $request->user($guard);

        if ($user !== null) {
            abort_unless(Gate::forUser($user)->allows(config()->string('ai-connector.gate')), 403);
        }

        return $next($request);
    }
}
