<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Admin;

use App\Infrastructure\Models\User;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use LogicException;

#[HandlesCommand(CreateAdminAccountCommand::class)]
final readonly class CreateAdminAccountCommandHandler implements CommandHandlerInterface
{
    public function handle(CommandInterface $command): int
    {
        if ( ! $command instanceof CreateAdminAccountCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        // `is_admin` is not mass assignable: only the commands of the administration accounts set it.
        $user = new User();
        $user->forceFill([
            'name' => $command->name,
            'email' => $command->email,
            'password' => $command->password,
            'is_admin' => $command->administrator,
        ])->save();

        return $user->id;
    }
}
