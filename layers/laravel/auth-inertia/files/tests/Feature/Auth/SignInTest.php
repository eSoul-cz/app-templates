<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class SignInTest extends TestCase
{
    public function test_the_login_page_renders_through_inertia(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('auth/Login'));
    }

    public function test_a_user_signs_in_and_lands_on_the_account_page(): void
    {
        $user = User::factory()->create(['email' => 'jana@example.test']);

        $this->post('/login', ['email' => 'jana@example.test', 'password' => 'password'])->assertRedirect('/account');

        $this->assertAuthenticatedAs($user);
        $this->get('/account')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Account')->where('auth.user.email', 'jana@example.test')->where('auth.user.is_admin', false),
        );
    }

    public function test_a_guest_who_opens_a_protected_page_signs_in_and_comes_back(): void
    {
        $user = User::factory()->create();

        $this->get('/account')->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/account');
    }

    public function test_the_intended_url_survives_the_sign_in(): void
    {
        $user = User::factory()->create();

        $this->withSession(['url.intended' => url('/oauth/authorize?client_id=x')])
            ->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(url('/oauth/authorize?client_id=x'));
    }

    public function test_a_wrong_password_is_refused(): void
    {
        $user = User::factory()->create();

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_too_many_attempts_are_throttled(): void
    {
        RateLimiter::clear('jana@example.test|127.0.0.1');
        User::factory()->create(['email' => 'jana@example.test']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', ['email' => 'jana@example.test', 'password' => 'wrong'])->assertStatus(302);
        }

        $this->post('/login', ['email' => 'jana@example.test', 'password' => 'password'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_a_user_signs_out(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_the_account_page_needs_a_user(): void
    {
        $this->get('/account')->assertRedirect('/login');
    }

    public function test_the_admin_flag_is_shared_with_the_pages(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/account')->assertInertia(
            fn (AssertableInertia $page) => $page->where('auth.user.is_admin', true),
        );
    }
}
