<?php

declare(strict_types=1);

namespace Tests\Feature\Models;

use App\Infrastructure\Models\User;
use Tests\TestCase;

final class UserTest extends TestCase
{
    public function test_the_administrator_flag_and_the_forced_change_are_not_mass_assignable(): void
    {
        $user = new User(['name' => 'Eva', 'email' => 'eva@example.com', 'password' => 'a-long-password-1', 'is_admin' => true, 'must_change_password' => true]);

        $this->assertArrayNotHasKey('is_admin', $user->getAttributes());
        $this->assertArrayNotHasKey('must_change_password', $user->getAttributes());
    }

    public function test_a_new_user_is_no_administrator_and_has_not_signed_in(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertFalse($user->is_admin);
        $this->assertFalse($user->must_change_password);
        $this->assertNull($user->last_login_at);
    }

    public function test_the_secrets_are_hidden_from_the_array_form(): void
    {
        $this->assertArrayNotHasKey('password', User::factory()->create()->toArray());
        $this->assertArrayNotHasKey('remember_token', User::factory()->create()->toArray());
    }
}
