<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Auth;

use App\Domain\Auth\UserAlreadyExists;
use App\Infrastructure\Models\User;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use LogicException;

#[HandlesCommand(CreateUserCommand::class)]
final readonly class CreateUserCommandHandler implements CommandHandlerInterface
{
    public function handle(CommandInterface $command): User
    {
        if ( ! $command instanceof CreateUserCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        $email = mb_strtolower($command->email);

        if (User::query()->where('email', $email)->exists()) {
            throw new UserAlreadyExists($email);
        }

        $user = new User(['name' => $command->name, 'email' => $email, 'password' => $command->password]);
        $user->forceFill(['is_admin' => $command->admin])->save();

        return $user;
    }
}
