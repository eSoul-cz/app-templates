<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Admin;

use App\Domain\Admin\AdminAccountRefused;
use App\Domain\Admin\AdminAccountRule;
use App\Infrastructure\Models\User;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use LogicException;

#[HandlesCommand(UpdateAdminAccountCommand::class)]
final readonly class UpdateAdminAccountCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ConnectionInterface $db) {}

    public function handle(CommandInterface $command): null
    {
        if ( ! $command instanceof UpdateAdminAccountCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        $this->db->transaction(static function () use ($command): void {
            // The administrators and the target are read under one lock, in id order: two changes at once queue
            // here, so the second sees the first and cannot take the last administrator away.
            $locked = User::query()
                ->where('is_admin', true)
                ->orWhereKey($command->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $target = $locked->get($command->id);

            if ( ! $target instanceof User) {
                throw new ModelNotFoundException()->setModel(User::class, [$command->id]);
            }

            $refusal = AdminAccountRule::refuseRoleChange(
                $target->is_admin,
                $command->administrator,
                $locked->contains(static fn (User $user): bool => $user->is_admin && ! $user->is($target)),
            );

            if ($refusal !== null) {
                throw new AdminAccountRefused($refusal);
            }

            $target->forceFill(['name' => $command->name, 'email' => $command->email, 'is_admin' => $command->administrator]);

            if ($command->password !== null && $command->password !== '') {
                $target->forceFill(['password' => $command->password]);
            }

            $target->save();
        });

        return null;
    }
}
