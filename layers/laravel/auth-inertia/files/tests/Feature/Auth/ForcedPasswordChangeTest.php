<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ForcedPasswordChangeTest extends TestCase
{
    public function test_such_a_user_reaches_nothing_but_the_password_settings_and_the_sign_out(): void
    {
        $this->actingAs($this->userWhoMustChangeThePassword());

        $this->get(route('dashboard'))->assertRedirect(route('password.edit'));
        $this->get('/')->assertRedirect(route('password.edit'));
        $this->get(route('password.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('settings/Password')->where('mustChangePassword', true));
        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_a_json_client_is_refused_instead_of_redirected(): void
    {
        $this->actingAs($this->userWhoMustChangeThePassword())
            ->getJson(route('dashboard'))
            ->assertForbidden()
            ->assertJson(['message' => __('sign-in.must_change_password')]);
    }

    public function test_an_ordinary_user_is_not_held_back(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
    }

    public function test_choosing_a_password_lifts_the_obligation_and_leads_to_the_dashboard(): void
    {
        $user = $this->userWhoMustChangeThePassword();

        $this->actingAs($user)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'a-new-password-1',
                'password_confirmation' => 'a-new-password-1',
            ])
            ->assertRedirect(route('dashboard'));

        $this->assertFalse($user->refresh()->must_change_password);
        $this->get(route('dashboard'))->assertOk();
    }

    private function userWhoMustChangeThePassword(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['must_change_password' => true])->save();

        return $user;
    }
}
