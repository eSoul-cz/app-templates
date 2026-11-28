<?php

declare(strict_types=1);

namespace Tests\Feature\AiConnector;

use App\Infrastructure\Models\Staff;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/**
 * The panel's users as the connector tests create and sign in them: Lunar staff. `is_admin` is Lunar's `admin` flag; a
 * member without it has no permission, so the gate use-ai-connector refuses them (the counterpart of a revoked right).
 * Overwrites the file of laravel/ai-connector.
 */
trait PanelUsers
{
    private static int $staffCounter = 0;

    /** @param  array<string, mixed>  $attributes  `is_admin`, `name` (first and last) and `email` are understood */
    protected function makeUser(array $attributes = []): Authenticatable&Model
    {
        $number = ++self::$staffCounter;
        [$first, $last] = array_pad(explode(' ', (string) ($attributes['name'] ?? "Staff {$number}"), 2), 2, 'Test');

        $staff = new Staff();
        $staff->forceFill([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $attributes['email'] ?? "staff{$number}@example.com",
            'password' => Hash::make('secret'),
            'admin' => (bool) ($attributes['is_admin'] ?? false),
        ])->save();

        return $staff;
    }

    protected function signIn(Authenticatable&Model $user): static
    {
        return $this->actingAs($user, 'staff');
    }

    protected function revokeAdmin(Authenticatable&Model $user): void
    {
        $user->forceFill(['admin' => false])->save();
    }
}
