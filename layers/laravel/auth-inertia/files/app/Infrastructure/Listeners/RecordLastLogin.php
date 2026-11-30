<?php

declare(strict_types=1);

namespace App\Infrastructure\Listeners;

use App\Infrastructure\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Records the time of a sign-in (a sign-in restored from the "remember me" cookie included) without touching `updated_at`.
 */
final class RecordLastLogin
{
    public function handle(Login $event): void
    {
        $user = $event->user;

        if ( ! $user instanceof User) {
            return;
        }

        User::withoutTimestamps(static fn (): bool => $user->forceFill(['last_login_at' => now()])->saveQuietly());
    }
}
