<?php

declare(strict_types=1);

namespace App\Domain\Providers;

use App\Infrastructure\Filament\Pages\ConnectedAssistants;
use App\Infrastructure\Models\Staff;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Lunar\Admin\Support\Facades\LunarPanel;

/**
 * Plugs the Lunar panel into the AI connector core: the tokens belong to Lunar staff (guard and provider `staff`), a guest of
 * the consent screen signs in at the Lunar panel login, and the page "Připojení asistenti" is added to the panel.
 * Must be registered after AiConnectorServiceProvider (whose default gates it redefines) and LunarPanelProvider.
 */
final class AiConnectorLunarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config()->set('ai-connector.user_provider', 'staff');
        config()->set('ai-connector.guard', 'staff');
        config()->set('ai-connector.login_route', config('ai-connector.login_route') ?? 'filament.lunar.auth.login');

        // LunarPanel::panel() holds one closure (the project's LunarPanelProvider owns it), so the page is added to the panel that
        // provider has registered; this must happen before Filament builds the panel's routes, hence in register().
        Filament::getPanel(LunarPanel::getPanel()->getId())->pages([ConnectedAssistants::class]);
    }

    public function boot(): void
    {
        // Lunar's package provider sets the auth provider `staff` on its own model in its boot(); ours extends it with Passport's tokens.
        config()->set('auth.providers.staff.model', Staff::class);

        // Whoever may open the panel and has been given something to do in it: Lunar lets every staff member sign in, but a
        // member without the admin flag and without any permission has nothing to manage, so no assistant either.
        Gate::define(config()->string('ai-connector.gate'), static fn (Authenticatable $user): bool => $user instanceof Staff
            && $user->canAccessPanel(LunarPanel::getPanel())
            && ($user->admin || $user->getAllPermissions()->isNotEmpty()));

        // Who lists and revokes the connections of others: a Lunar admin.
        Gate::define(config()->string('ai-connector.manage_gate'), static fn (Authenticatable $user): bool => $user instanceof Staff && $user->admin);
    }
}
