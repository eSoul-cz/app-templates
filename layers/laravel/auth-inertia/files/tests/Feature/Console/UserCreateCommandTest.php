<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Infrastructure\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class UserCreateCommandTest extends TestCase
{
    public function test_it_creates_a_user_who_can_sign_in_and_prints_no_password(): void
    {
        $this->artisan('user:create', ['email' => 'Eva@Example.com', '--name' => 'Eva'])
            ->expectsQuestion('Password', 'a-long-password-1')
            ->expectsQuestion('Repeat the password', 'a-long-password-1')
            ->expectsOutputToContain('User eva@example.com created.')
            ->doesntExpectOutputToContain('a-long-password-1')
            ->assertSuccessful();

        $user = User::query()->where('email', 'eva@example.com')->firstOrFail();
        $this->assertSame('Eva', $user->name);
        $this->assertTrue(Hash::check('a-long-password-1', $user->password));
        $this->assertFalse($user->is_admin);
        $this->assertFalse($user->must_change_password);

        $this->post(route('login'), ['email' => 'eva@example.com', 'password' => 'a-long-password-1'])->assertRedirect(route('dashboard'));
    }

    public function test_it_creates_an_administrator_who_must_change_the_password(): void
    {
        $this->artisan('user:create', ['email' => 'admin@example.com', '--name' => 'Admin', '--admin' => true, '--must-change-password' => true])
            ->expectsQuestion('Password', 'a-long-password-1')
            ->expectsQuestion('Repeat the password', 'a-long-password-1')
            ->expectsOutputToContain('Administrator admin@example.com created.')
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $this->assertTrue($user->is_admin);
        $this->assertTrue($user->must_change_password);
    }

    public function test_it_asks_for_the_name_when_there_is_no_option(): void
    {
        $this->artisan('user:create', ['email' => 'eva@example.com'])
            ->expectsQuestion('Name', 'Eva Nováková')
            ->expectsQuestion('Password', 'a-long-password-1')
            ->expectsQuestion('Repeat the password', 'a-long-password-1')
            ->assertSuccessful();

        $this->assertSame('Eva Nováková', User::query()->where('email', 'eva@example.com')->firstOrFail()->name);
    }

    public function test_it_refuses_a_second_account_with_the_same_address(): void
    {
        User::factory()->create(['email' => 'eva@example.com']);

        $this->artisan('user:create', ['email' => 'EVA@example.com', '--name' => 'Eva'])->assertFailed();

        $this->assertSame(1, User::query()->count());
    }

    public function test_it_refuses_a_name_longer_than_the_column_before_asking_for_the_password(): void
    {
        $this->artisan('user:create', ['email' => 'eva@example.com', '--name' => str_repeat('a', 256)])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_it_refuses_an_invalid_address(): void
    {
        $this->artisan('user:create', ['email' => 'not-an-address', '--name' => 'Eva'])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_it_creates_nothing_when_the_two_passwords_differ(): void
    {
        $this->artisan('user:create', ['email' => 'eva@example.com', '--name' => 'Eva'])
            ->expectsQuestion('Password', 'a-long-password-1')
            ->expectsQuestion('Repeat the password', 'another-password-2')
            ->assertFailed();

        $this->assertSame(0, User::query()->count());
    }

    public function test_it_does_not_run_without_a_terminal(): void
    {
        $this->artisan('user:create', ['email' => 'eva@example.com', '--name' => 'Eva', '--no-interaction' => true])->assertFailed();

        $this->assertSame(0, User::query()->count());
    }
}
