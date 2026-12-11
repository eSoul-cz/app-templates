<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class PasswordResetTest extends TestCase
{
    public function test_the_forgot_password_page_renders(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/ForgotPassword'));
    }

    public function test_an_account_and_an_unknown_address_get_the_same_answer_and_only_the_account_gets_a_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'eva@example.com']);

        $known = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'Eva@Example.com']);
        $unknown = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.com']);

        $known->assertRedirect(route('password.request'))->assertSessionHas('status', __('sign-in.reset_link_sent'));
        $unknown->assertRedirect(route('password.request'))->assertSessionHas('status', __('sign-in.reset_link_sent'));
        $known->assertSessionHasNoErrors();
        $unknown->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_the_link_request_needs_an_email_address(): void
    {
        $this->post(route('password.email'), ['email' => 'not an address'])->assertSessionHasErrors('email');
        $this->post(route('password.email'), ['email' => ['eva@example.com']])->assertSessionHasErrors('email');
    }

    public function test_the_link_requests_of_one_address_are_throttled_whether_or_not_the_account_exists(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'eva@example.com']);

        foreach (['eva@example.com', 'nobody@example.com'] as $email) {
            for ($request = 0; $request < 5; $request++) {
                $this->post(route('password.email'), ['email' => $email])->assertSessionHasNoErrors();
            }

            // The sixth request for the same address is refused from another client address too (the limit is per address).
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.' . random_int(10, 250)])
                ->post(route('password.email'), ['email' => $email])
                ->assertSessionHasErrors(['email']);

            $this->flushSession();
        }
    }

    public function test_the_link_requests_of_one_client_address_are_throttled(): void
    {
        Notification::fake();

        for ($request = 1; $request <= 5; $request++) {
            $this->post(route('password.email'), ['email' => "user{$request}@example.com"])->assertSessionHasNoErrors();
        }

        $this->post(route('password.email'), ['email' => 'user6@example.com'])->assertSessionHasErrors('email');
    }

    public function test_the_reset_page_shows_the_address_of_the_link(): void
    {
        $this->get(route('password.reset', ['token' => 'abc', 'email' => 'eva@example.com']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/ResetPassword')->where('token', 'abc')->where('email', 'eva@example.com'));
    }

    public function test_the_reset_page_opens_with_an_empty_address_when_the_query_holds_no_string(): void
    {
        $this->get(route('password.reset', ['token' => 'abc', 'email' => ['eva@example.com']]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/ResetPassword')->where('email', ''));
    }

    public function test_a_valid_link_sets_the_password_clears_the_forced_change_and_does_not_sign_in(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-token']);
        $user->forceFill(['must_change_password' => true])->save();
        $token = Password::createToken($user);

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'a-new-password-1',
            'password_confirmation' => 'a-new-password-1',
        ])->assertRedirect(route('login'))->assertSessionHas('status', __('sign-in.password_reset'));

        $user->refresh();
        $this->assertTrue(Hash::check('a-new-password-1', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertNotSame('old-token', $user->remember_token);
        $this->assertGuest();
    }

    public function test_a_wrong_token_and_an_unknown_address_get_the_same_answer(): void
    {
        $user = User::factory()->create();
        $payload = ['password' => 'a-new-password-1', 'password_confirmation' => 'a-new-password-1'];

        $wrongToken = $this->post(route('password.store'), [...$payload, 'token' => 'nope', 'email' => $user->email]);
        $unknownAddress = $this->post(route('password.store'), [...$payload, 'token' => Password::createToken($user), 'email' => 'nobody@example.com']);

        $wrongToken->assertSessionHasErrors(['email' => __('sign-in.reset_invalid')]);
        $unknownAddress->assertSessionHasErrors(['email' => __('sign-in.reset_invalid')]);
        $this->assertFalse(Hash::check('a-new-password-1', $user->refresh()->password));
    }

    public function test_the_new_password_must_follow_the_password_rules(): void
    {
        $user = User::factory()->create();

        $this->post(route('password.store'), [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
    }

    public function test_a_signed_in_user_has_no_reset_pages(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('password.request'))->assertRedirect(route('dashboard'));
        $this->get(route('password.reset', ['token' => 'abc']))->assertRedirect(route('dashboard'));
    }
}
