<?php

declare(strict_types=1);

namespace App\Domain\Providers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

/**
 * Plugs the Inertia application into the AI connector core. Must be registered after AiConnectorServiceProvider,
 * whose default gate it redefines. The consent screen's guest goes to the Fortify route `login` (the core's default),
 * which keeps the intended URL.
 */
final class AiConnectorInertiaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Any signed-in user may connect an assistant: it acts as that user and never has more rights than they do. A project that
        // enables public registration (AUTH_REGISTRATION_ENABLED) or has roles narrows this gate (for example to `is_admin`).
        Gate::define(config()->string('ai-connector.gate'), static fn (Authenticatable $user): bool => true);

        Route::group([], base_path('routes/ai-connector-inertia.php'));

        // The account page links to the connections page while the connector is on.
        Inertia::share('connectedAssistantsUrl', static fn (): ?string => config()->boolean('ai-connector.enabled') ? route('ai-connector.assistants.index') : null);
    }
}
