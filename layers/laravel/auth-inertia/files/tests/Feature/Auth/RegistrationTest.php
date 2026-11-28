<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\TestCase;

/** Registration is not routed by default (AUTH_REGISTRATION_ENABLED is off). */
final class RegistrationTest extends TestCase
{
    public function test_registration_does_not_exist_by_default(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'Jana', 'email' => 'jana@example.test', 'password' => 'a-new-Passw0rd-1', 'password_confirmation' => 'a-new-Passw0rd-1'])->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    }
}
