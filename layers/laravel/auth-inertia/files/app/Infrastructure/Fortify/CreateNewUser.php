<?php

declare(strict_types=1);

namespace App\Infrastructure\Fortify;

use App\Domain\CQRS\Command\Auth\CreateUserCommand;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/** Self-registration (only routed while AUTH_REGISTRATION_ENABLED is on). A registered user is never an admin. */
final class CreateNewUser implements CreatesNewUsers
{
    /** @param  array<string, mixed>  $input */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ])->validate();

        return CommandBus::dispatch(new CreateUserCommand(
            name: Arr::string($validated, 'name'),
            email: Arr::string($validated, 'email'),
            password: Arr::string($validated, 'password'),
        ));
    }
}
