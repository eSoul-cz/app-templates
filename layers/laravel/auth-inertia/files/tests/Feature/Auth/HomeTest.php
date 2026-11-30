<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class HomeTest extends TestCase
{
    public function test_a_guest_is_sent_from_the_home_page_to_the_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_a_signed_in_user_is_sent_from_the_home_page_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_the_dashboard_is_for_signed_in_users_and_shares_the_user_without_secrets(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $user = User::factory()->create(['name' => 'Eva Nováková', 'email' => 'eva@example.com'])->refresh();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(
                fn (AssertableInertia $page) => $page
                    ->component('Dashboard')
                    ->where('auth.user', [
                        'id' => $user->id,
                        'name' => 'Eva Nováková',
                        'email' => 'eva@example.com',
                        'is_admin' => false,
                    ])
                    ->has('translations.sign-in.login.title'),
            );
    }

    public function test_a_signed_in_page_is_not_cached_by_the_browser(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_the_shared_user_is_empty_for_a_guest(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/Login')->where('auth.user', null));
    }

    public function test_there_is_no_registration(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret-password-1', 'password_confirmation' => 'secret-password-1'])->assertNotFound();
    }
}
