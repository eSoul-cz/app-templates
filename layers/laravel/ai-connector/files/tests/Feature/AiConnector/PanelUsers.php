<?php

declare(strict_types=1);

namespace Tests\Feature\AiConnector;

use App\Infrastructure\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * The user of the panel as the tests create and sign in them: the application's `User` with an `is_admin` flag.
 * A panel whose users are another model (Lunar: its staff) overwrites this one file and the core tests keep working.
 */
trait PanelUsers
{
    /** @param  array<string, mixed>  $attributes  `is_admin` true for whoever may use the panel (the default gate) */
    protected function makeUser(array $attributes = []): Authenticatable&Model
    {
        return User::factory()->create($attributes);
    }

    /** Signs the user in at the session guard of the panel (the consent screen needs it). */
    protected function signIn(Authenticatable&Model $user): static
    {
        return $this->actingAs($user, config()->string('ai-connector.guard'));
    }

    /** The user loses the right to use the panel (the default gate). */
    protected function revokeAdmin(Authenticatable&Model $user): void
    {
        $user->forceFill(['is_admin' => false])->save();
    }
}
