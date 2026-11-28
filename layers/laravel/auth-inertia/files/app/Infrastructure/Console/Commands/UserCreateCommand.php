<?php

declare(strict_types=1);

namespace App\Infrastructure\Console\Commands;

use App\Domain\Auth\UserAlreadyExists;
use App\Domain\CQRS\Command\Auth\CreateUserCommand;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class UserCreateCommand extends Command
{
    protected $signature = 'user:create
        {email : E-mail address (the login)}
        {--name= : Full name (asked for when missing)}
        {--password= : Password (asked for when missing; avoid it on a shared shell, it lands in the history)}
        {--admin : Make the user an administrator (users.is_admin)}';

    protected $description = 'Create a user who can sign in';

    public function handle(): int
    {
        $name = $this->option('name');
        $password = $this->option('password');

        $name = is_string($name) && $name !== '' ? $name : $this->ask('Name');
        $password = is_string($password) && $password !== '' ? $password : $this->secret('Password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $this->argument('email'), 'password' => $password],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:255'], 'password' => ['required', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();

        $email = Arr::string($data, 'email');

        try {
            CommandBus::dispatch(new CreateUserCommand(Arr::string($data, 'name'), $email, Arr::string($data, 'password'), (bool) $this->option('admin')));
        } catch (UserAlreadyExists $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("User {$email} created" . ($this->option('admin') ? ' as an administrator.' : '.'));

        return self::SUCCESS;
    }
}
