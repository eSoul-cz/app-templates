<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    public function test_a_guest_sees_the_login_page_and_a_signed_in_user_does_not(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/Login'));

        $this->actingAs(User::factory()->create())->get(route('login'))->assertRedirect(route('dashboard'));
    }

    public function test_a_user_signs_in_with_the_right_password_and_gets_a_new_session_id(): void
    {
        $user = User::factory()->create(['email' => 'eva@example.com']);
        $this->startSession();
        $sessionId = $this->app['session.store']->getId();

        $this->post(route('login'), ['email' => 'EVA@example.com', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionId, $this->app['session.store']->getId());
    }

    public function test_the_page_the_guest_asked_for_is_the_page_after_the_sign_in(): void
    {
        $user = User::factory()->create();

        $this->get(route('password.edit'))->assertRedirect(route('login'));

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('password.edit'));
    }

    public function test_a_wrong_password_and_an_unknown_account_get_the_same_answer(): void
    {
        $user = User::factory()->create();

        $wrongPassword = $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong']);
        $unknownAccount = $this->post(route('login'), ['email' => 'nobody@example.com', 'password' => 'wrong']);

        $wrongPassword->assertSessionHasErrors(['email' => __('sign-in.failed')]);
        $unknownAccount->assertSessionHasErrors(['email' => __('sign-in.failed')]);
        $this->assertGuest();
    }

    public function test_the_email_and_the_password_are_required(): void
    {
        $this->post(route('login'), [])->assertSessionHasErrors(['email', 'password']);
    }

    public function test_five_wrong_attempts_lock_the_address_and_account_pair_even_for_the_right_password(): void
    {
        Event::fake([Lockout::class]);
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => __('sign-in.failed')]);
        }

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        // The lock message in the locale the request ran in (an application with a locale middleware, the `i18n` addon, answers in its own).
        $this->assertStringStartsWith(Str::before(__('sign-in.throttle'), ':seconds'), session('errors')->first('email'));
        Event::assertDispatched(Lockout::class);

        // Another address is not locked by the attempts of this one.
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_an_account_is_locked_after_many_wrong_attempts_from_different_addresses(): void
    {
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.' . $attempt])
                ->post(route('login'), ['email' => $user->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => __('sign-in.failed')]);
        }

        // A fresh address with the right password is refused too: the account itself is throttled.
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
            ->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_one_client_address_is_locked_after_many_wrong_attempts_on_different_accounts(): void
    {
        $user = User::factory()->create();

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->post(route('login'), ['email' => "account{$attempt}@example.com", 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => __('sign-in.failed')]);
        }

        // The right password of a real account is refused from this address, and a success elsewhere would not have reset the count.
        $this->flushSession();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        // The lock message in the locale the request ran in (an application with a locale middleware, the `i18n` addon, answers in its own).
        $this->assertStringStartsWith(Str::before(__('sign-in.throttle'), ':seconds'), session('errors')->first('email'));
    }

    public function test_an_email_that_is_not_a_string_is_a_validation_error(): void
    {
        $this->post(route('login'), ['email' => ['eva@example.com'], 'password' => 'secret'])->assertSessionHasErrors('email');
    }

    public function test_the_browser_history_of_the_pages_is_encrypted(): void
    {
        $response = $this->get(route('login'));

        $this->assertTrue($response->viewData('page')['encryptHistory']);
    }

    public function test_a_successful_sign_in_clears_the_failed_attempts(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));

        $this->assertSame(0, RateLimiter::attempts('sign-in-account|' . $user->email));
        $this->assertSame(0, RateLimiter::attempts('sign-in|' . $user->email . '|127.0.0.1'));
    }

    public function test_the_last_sign_in_is_recorded_without_touching_updated_at(): void
    {
        $user = User::factory()->create(['updated_at' => now()->subYear()]);
        $updatedAt = $user->updated_at;

        $this->assertNull($user->last_login_at);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);

        $user->refresh();
        $this->assertNotNull($user->last_login_at);
        $this->assertEquals($updatedAt, $user->updated_at);
    }

    public function test_a_sign_out_ends_the_session_and_the_page_history(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->startSession();
        $token = $this->app['session.store']->token();

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('inertia.clear_history', true);
        $this->assertGuest();
        $this->assertNotSame($token, $this->app['session.store']->token());
    }

    public function test_a_guest_cannot_sign_out(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
    }
}
