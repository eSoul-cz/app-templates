<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** AUTH_REGISTRATION_ENABLED=true: the switch is read when config/fortify.php loads, so the test boots the application with it on. */
final class RegistrationEnabledTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_ENV['AUTH_REGISTRATION_ENABLED'], $_SERVER['AUTH_REGISTRATION_ENABLED']);

        parent::tearDown();
    }

    /** Boots the application with the switch on, after the `.env` file was read (a developer's `.env` must not decide this test). */
    public function createApplication(): Application
    {
        $app = require Application::inferBasePath() . '/bootstrap/app.php';
        $app->beforeBootstrapping(LoadConfiguration::class, static function (): void {
            $_ENV['AUTH_REGISTRATION_ENABLED'] = $_SERVER['AUTH_REGISTRATION_ENABLED'] = 'true';
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    public function test_a_visitor_registers_when_it_is_switched_on(): void
    {
        $this->get('/register')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/Register'));
        $this->post('/register', ['name' => 'Jana', 'email' => 'Jana@Example.test', 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])
            ->assertRedirect('/account');

        $user = User::query()->where('email', 'jana@example.test')->sole();
        $this->assertAuthenticatedAs($user);
        self::assertFalse($user->is_admin);
    }

    public function test_registration_cannot_make_an_admin_or_reuse_an_email(): void
    {
        User::factory()->create(['email' => 'jana@example.test']);

        $this->post('/register', ['name' => 'Jana', 'email' => 'jana@example.test', 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])
            ->assertSessionHasErrors('email');

        $this->post('/register', ['name' => 'Petr', 'email' => 'petr@example.test', 'is_admin' => true, 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])
            ->assertRedirect('/account');

        self::assertFalse(User::query()->where('email', 'petr@example.test')->sole()->is_admin);
    }
}
