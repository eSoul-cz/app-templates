<?php

declare(strict_types=1);

namespace App\Infrastructure\Fortify;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

final class ResetUserPassword implements ResetsUserPasswords
{
    /** @param  array<string, mixed>  $input */
    public function reset(Authenticatable $user, array $input): void
    {
        $validated = Validator::make($input, [
            'password' => ['required', 'confirmed', Password::defaults()],
        ])->validate();

        // The model's `hashed` cast hashes it.
        $user->forceFill(['password' => $validated['password']])->save();
    }
}
