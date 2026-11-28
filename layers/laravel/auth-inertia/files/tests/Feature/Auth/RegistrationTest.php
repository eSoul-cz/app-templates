<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Registration is routed only while AUTH_REGISTRATION_ENABLED is on (config/fortify.php is read at boot). */
final class RegistrationTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_ENV['AUTH_REGISTRATION_ENABLED'], $_SERVER['AUTH_REGISTRATION_ENABLED']);

        parent::tearDown();
    }

    public function test_registration_does_not_exist_by_default(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'Jana', 'email' => 'jana@example.test', 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_visitor_registers_when_it_is_switched_on(): void
    {
        $this->bootWithRegistration();

        $this->get('/register')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/Register'));
        $this->post('/register', ['name' => 'Jana', 'email' => 'Jana@Example.test', 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])
            ->assertRedirect('/account');

        $user = User::query()->where('email', 'jana@example.test')->sole();
        $this->assertAuthenticatedAs($user);
        self::assertFalse($user->is_admin);
    }

    public function test_registration_cannot_make_an_admin_or_reuse_an_email(): void
    {
        $this->bootWithRegistration();
        User::factory()->create(['email' => 'jana@example.test']);

        $this->post('/register', ['name' => 'Jana', 'email' => 'jana@example.test', 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])
            ->assertSessionHasErrors('email');

        $this->post('/register', ['name' => 'Petr', 'email' => 'petr@example.test', 'is_admin' => true, 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])
            ->assertRedirect('/account');

        self::assertFalse(User::query()->where('email', 'petr@example.test')->sole()->is_admin);
    }

    private function bootWithRegistration(): void
    {
        $_ENV['AUTH_REGISTRATION_ENABLED'] = $_SERVER['AUTH_REGISTRATION_ENABLED'] = 'true';

        // The routes were registered at boot with the switch off; boot the application again with it on.
        $this->refreshApplication();
    }
}
