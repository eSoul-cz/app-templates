<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Infrastructure\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class PasswordChangeTest extends TestCase
{
    public function test_a_user_changes_the_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('password.edit'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'a-new-password-1',
                'password_confirmation' => 'a-new-password-1',
            ])
            ->assertRedirect(route('password.edit'))
            ->assertSessionHas('status', __('sign-in.password_changed'));

        $this->assertTrue(Hash::check('a-new-password-1', $user->refresh()->password));
    }

    public function test_the_current_password_is_checked_and_the_new_one_must_differ_and_follow_the_rules(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->put(route('password.update'), ['current_password' => 'wrong', 'password' => 'a-new-password-1', 'password_confirmation' => 'a-new-password-1'])
            ->assertSessionHasErrors('current_password');
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'password', 'password_confirmation' => 'password'])
            ->assertSessionHasErrors('password');
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'a-new-password-1', 'password_confirmation' => 'another-one-123'])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_a_guest_cannot_change_a_password(): void
    {
        $this->put(route('password.update'), [])->assertRedirect(route('login'));
    }

    public function test_the_change_ends_the_other_sessions_and_the_remember_cookies_but_not_this_one(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $oldHash = $user->password;

        // This device: signed in, and its session holds the hash of the password it signed in with.
        $this->actingAs($user)
            ->withSession(['password_hash_web' => $oldHash])
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'a-new-password-1',
                'password_confirmation' => 'a-new-password-1',
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertNotSame('old-remember-token', $user->remember_token);
        $this->assertNotSame($oldHash, $user->password);

        // This device renewed the hash of its session and stays signed in.
        $this->get(route('dashboard'))->assertOk();

        // Another device still holds the old hash in its session: its next request signs it out.
        $this->flushSession();
        $this->actingAs($user)
            ->withSession(['password_hash_web' => $oldHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
