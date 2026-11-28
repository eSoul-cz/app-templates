<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class UserCreateCommandTest extends TestCase
{
    public function test_it_creates_a_user_who_can_sign_in(): void
    {
        $this->artisan('user:create', ['email' => 'Jana@Example.test', '--name' => 'Jana Nováková', '--password' => 'a-new-Passw0rd-1'])->assertSuccessful();

        $user = User::query()->where('email', 'jana@example.test')->sole();
        self::assertSame('Jana Nováková', $user->name);
        self::assertFalse($user->is_admin);
        self::assertTrue(Hash::check('a-new-Passw0rd-1', $user->password));

        $this->post('/login', ['email' => 'jana@example.test', 'password' => 'a-new-Passw0rd-1'])->assertRedirect('/account');
    }

    public function test_the_admin_option_sets_the_flag(): void
    {
        $this->artisan('user:create', ['email' => 'admin@example.test', '--name' => 'Admin', '--password' => 'a-new-Passw0rd-1', '--admin' => true])->assertSuccessful();

        self::assertTrue(User::query()->where('email', 'admin@example.test')->sole()->is_admin);
    }

    public function test_it_asks_for_the_missing_name_and_password(): void
    {
        $this->artisan('user:create', ['email' => 'asked@example.test'])
            ->expectsQuestion('Name', 'Asked')
            ->expectsQuestion('Password', 'a-new-Passw0rd-1')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'asked@example.test', 'name' => 'Asked']);
    }

    public function test_it_refuses_an_existing_email(): void
    {
        User::factory()->create(['email' => 'jana@example.test']);

        $this->artisan('user:create', ['email' => 'jana@example.test', '--name' => 'Jana', '--password' => 'a-new-Passw0rd-1'])->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_it_refuses_a_weak_password_and_a_bad_email(): void
    {
        $this->artisan('user:create', ['email' => 'jana@example.test', '--name' => 'Jana', '--password' => 'x'])->assertFailed();
        $this->artisan('user:create', ['email' => 'not-an-email', '--name' => 'Jana', '--password' => 'a-new-Passw0rd-1'])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
