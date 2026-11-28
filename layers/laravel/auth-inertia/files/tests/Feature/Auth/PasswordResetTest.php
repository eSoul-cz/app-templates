<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class PasswordResetTest extends TestCase
{
    public function test_the_forgot_password_page_renders(): void
    {
        $this->get('/forgot-password')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/ForgotPassword'));
    }

    public function test_a_reset_link_is_mailed(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_the_reset_page_gets_the_token_and_the_email(): void
    {
        $this->get('/reset-password/abc?email=jana@example.test')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('auth/ResetPassword')->where('token', 'abc')->where('email', 'jana@example.test'),
        );
    }

    public function test_the_password_is_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'a-new-Passw0rd-1',
            'password_confirmation' => 'a-new-Passw0rd-1',
        ])->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'a-new-Passw0rd-1'])->assertRedirect('/account');
    }

    public function test_a_bad_token_changes_nothing(): void
    {
        $user = User::factory()->create();

        $this->from('/reset-password/bad')->post('/reset-password', [
            'token' => 'bad',
            'email' => $user->email,
            'password' => 'a-new-Passw0rd-1',
            'password_confirmation' => 'a-new-Passw0rd-1',
        ])->assertSessionHasErrors('email');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/account');
    }
}
