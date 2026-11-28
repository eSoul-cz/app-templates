<?php

declare(strict_types=1);

namespace Tests\Feature\AiConnector;

use App\Infrastructure\Models\Staff;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/** The connector on Lunar: tokens belong to staff, the panel login is the consent screen's login, the gates follow Lunar. */
final class LunarPanelTest extends AiConnectorTestCase
{
    public function test_the_connector_is_wired_to_lunar_staff_and_the_panel_login(): void
    {
        self::assertSame('staff', config('ai-connector.user_provider'));
        self::assertSame('staff', config('ai-connector.guard'));
        self::assertSame(Staff::class, config('auth.providers.staff.model'));
        self::assertTrue(Route::has((string) config('ai-connector.login_route')));
        self::assertSame('admin/connected-assistants', Route::getRoutes()->getByName('filament.lunar.pages.connected-assistants')?->uri());
    }

    public function test_a_guest_of_the_consent_screen_is_sent_to_the_lunar_login(): void
    {
        $this->get('/oauth/authorize?' . http_build_query(['client_id' => $this->registerClient(), 'response_type' => 'code', 'redirect_uri' => self::REDIRECT_URI, 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256']))
            ->assertRedirect(url('/admin/login'));
    }

    public function test_a_token_acts_as_the_staff_member_and_the_customer_user_model_is_not_involved(): void
    {
        $staff = $this->makeUser(['name' => 'Jana Nováková', 'is_admin' => true]);
        $token = $this->connectAssistant($staff);

        $this->callTool($token, 'whoami')->assertOk()->assertJsonPath('result.structuredContent.name', 'Jana Nováková');
    }

    public function test_the_gates_follow_lunar_admin_and_permissions(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);
        $nobody = $this->makeUser();
        $manager = $this->makeUser();
        $manager->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('catalog:manage-products', 'staff'));
        $gate = config()->string('ai-connector.gate');
        $manage = config()->string('ai-connector.manage_gate');

        self::assertTrue(Gate::forUser($admin)->allows($gate));
        self::assertTrue(Gate::forUser($admin)->allows($manage));
        self::assertTrue(Gate::forUser($manager)->allows($gate));
        self::assertFalse(Gate::forUser($manager)->allows($manage));
        self::assertFalse(Gate::forUser($nobody)->allows($gate));
        $this->signIn($nobody)->get('/oauth/authorize')->assertForbidden();
    }
}
