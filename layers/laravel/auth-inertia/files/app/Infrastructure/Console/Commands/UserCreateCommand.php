<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Commands;

use App\Infrastructure\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates an account. The password is asked for with hidden input and is never an argument or an option (so it
 * stays out of the shell history and the process list), never printed and never sent by e-mail; the first account
 * of an environment is created in its container, and the password is kept in the team's password manager.
 */
final class UserCreateCommand extends Command
{
    protected $signature = 'user:create
        {email : E-mail address, the sign-in name}
        {--name= : Name of the user (asked for when omitted)}
        {--admin : Make the user an administrator (users.is_admin)}
        {--must-change-password : Force the user to choose their own password at the first sign-in}';

    protected $description = 'Create a user (asks for the password; interactive only)';

    public function handle(): int
    {
        if ( ! $this->input->isInteractive()) {
            $this->components->error('The password is asked for with hidden input, so this command runs interactively only.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('email')));

        $emailErrors = Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ])->errors();

        if ($emailErrors->isNotEmpty()) {
            $this->components->error($emailErrors->first());

            return self::FAILURE;
        }

        $name = $this->option('name');
        $name = is_string($name) && trim($name) !== '' ? trim($name) : text(label: 'Name', required: true);

        // The same rule for the option and the prompt, before the password is asked for.
        $nameErrors = Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:255']])->errors();

        if ($nameErrors->isNotEmpty()) {
            $this->components->error($nameErrors->first());

            return self::FAILURE;
        }

        $password = password(
            label: 'Password',
            required: true,
            validate: function (string $value): ?string {
                $errors = Validator::make(['password' => $value], ['password' => [Password::defaults()]])->errors();

                return $errors->isEmpty() ? null : $errors->first();
            },
        );

        $confirmation = password(label: 'Repeat the password', required: true);

        if ($confirmation !== $password) {
            $this->components->error('The passwords do not match. No user was created.');

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill([
            'is_admin' => (bool) $this->option('admin'),
            'must_change_password' => (bool) $this->option('must-change-password'),
        ])->save();

        $this->components->info(sprintf('%s %s created.', $user->is_admin ? 'Administrator' : 'User', $user->email));

        return self::SUCCESS;
    }
}
