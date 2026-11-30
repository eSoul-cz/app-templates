<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user whose password was set by somebody else (`must_change_password`) reaches nothing but the password
 * settings and the sign-out until they choose their own.
 */
final class EnsurePasswordIsChanged
{
    private const array ALLOWED_ROUTES = ['password.edit', 'password.update', 'logout'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ( ! $user instanceof User || ! $user->must_change_password || $request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        // An Inertia visit is a JSON-less XHR that follows the redirect; any other JSON client gets the refusal.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => __('sign-in.must_change_password')], 403);
        }

        return redirect()->route('password.edit');
    }
}
