<?php

declare(strict_types=1);

namespace Tests\Feature\AiConnector;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** The core takes the gate and the login route from the configuration, so a panel layer can plug in its own. */
final class PanelContractTest extends AiConnectorTestCase
{
    public function test_a_configured_gate_decides_who_may_connect_and_keep_using_the_connection(): void
    {
        config()->set('ai-connector.gate', 'panel-staff');
        Gate::define('panel-staff', static fn (Authenticatable $user): bool => data_get($user, 'email') === 'staff@example.com');

        $staff = $this->makeUser(['email' => 'staff@example.com', 'is_admin' => false]);

        $token = $this->connectAssistant($staff);
        $this->callTool($token, 'whoami')->assertOk();

        // The default is_admin rule does not apply once another gate is configured.
        $this->signIn($this->makeUser(['is_admin' => true]))->get('/oauth/authorize')->assertForbidden();

        $staff->forceFill(['email' => 'left@example.com'])->save();
        $this->callTool($token, 'whoami')->assertForbidden();
    }

    public function test_a_guest_of_the_consent_screen_is_sent_to_the_configured_login_route(): void
    {
        config()->set('ai-connector.login_route', 'panel.login');
        Route::get('/panel/sign-in', static fn (): string => 'login')->name('panel.login');
        Route::getRoutes()->refreshNameLookups();

        $this->get('/oauth/authorize?' . http_build_query(['client_id' => $this->registerClient(), 'response_type' => 'code', 'redirect_uri' => self::REDIRECT_URI, 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']))
            ->assertRedirect(url('/panel/sign-in'));
    }
}
