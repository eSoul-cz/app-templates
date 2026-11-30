<?php

declare(strict_types=1);

namespace App\Domain\Providers;

use App\Infrastructure\Listeners\RecordLastLogin;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/**
 * Wires the sign-in of laravel/auth-inertia into the application. Its middleware are registered in bootstrap/app.php.
 */
final class SignInServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(Login::class, RecordLastLogin::class);

        // The one password rule of the application: the reset, the change and `user:create` all use Password::defaults().
        // The leaked-password check calls an external service, so it runs only where real passwords are chosen.
        Password::defaults(
            fn (): Password => $this->app->isProduction() ? Password::min(12)->uncompromised() : Password::min(12),
        );
    }
}
