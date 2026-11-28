<?php

declare(strict_types=1);

namespace App\Domain\Providers;

use App\Infrastructure\Fortify\CreateNewUser;
use App\Infrastructure\Fortify\ResetUserPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

/** Plugs Laravel Fortify (headless) into the application: Inertia pages for its routes and the project's own actions. */
final class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::loginView(static fn () => Inertia::render('auth/Login'));
        Fortify::requestPasswordResetLinkView(static fn () => Inertia::render('auth/ForgotPassword'));
        Fortify::resetPasswordView(static fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'token' => $request->route('token'),
            'email' => $request->query('email'),
        ]));
        Fortify::registerView(static fn () => Inertia::render('auth/Register'));

        // Fortify routes `POST /login` through `throttle:login` (config fortify.limiters.login) and leaves the limiter to the application.
        RateLimiter::for('login', static fn (Request $request): Limit => Limit::perMinute(5)->by(Str::transliterate(Str::lower($request->string('email')->toString()) . '|' . $request->ip())));

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }
}
