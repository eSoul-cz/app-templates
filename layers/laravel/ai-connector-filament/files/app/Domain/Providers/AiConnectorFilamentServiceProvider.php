<?php

declare(strict_types=1);

namespace App\Domain\Providers;

use App\Domain\Providers\Filament\AdminPanelProvider;
use App\Infrastructure\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use LogicException;

/**
 * Plugs the Filament admin panel into the AI connector core: whoever may open the panel may connect an assistant,
 * and a guest of the consent screen signs in at the panel login. Must be registered after AiConnectorServiceProvider,
 * whose default gate it redefines.
 */
final class AiConnectorFilamentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // A project's own AI_CONNECTOR_LOGIN_ROUTE wins.
        config()->set('ai-connector.login_route', config('ai-connector.login_route') ?? 'filament.' . AdminPanelProvider::PANEL_ID . '.auth.login');
    }

    public function boot(): void
    {
        Gate::define(config()->string('ai-connector.gate'), static fn (User $user): bool => $user->canAccessPanel(
            Filament::getPanel(AdminPanelProvider::PANEL_ID) ?? throw new LogicException('The admin panel is not registered.'),
        ));
    }
}
