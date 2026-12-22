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

#[HandlesCommand(RevokeAdminAccessCommand::class)]
final readonly class RevokeAdminAccessCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ConnectionInterface $db) {}

    public function handle(CommandInterface $command): null
    {
        if ( ! $command instanceof RevokeAdminAccessCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        $this->db->transaction(static function () use ($command): void {
            // The same locking read as the update, so two revocations at once cannot remove the last administrator.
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

            $refusal = AdminAccountRule::refuseRevocation(
                $target->id === $command->actorId,
                $target->is_admin,
                $locked->contains(static fn (User $user): bool => $user->is_admin && ! $user->is($target)),
            );

            if ($refusal !== null) {
                throw new AdminAccountRefused($refusal);
            }

            if ( ! $target->is_admin) {
                return;
            }

            // The row stays: a deletion would null or cascade whatever points at the account.
            $target->forceFill(['is_admin' => false])->save();
        });

        return null;
    }
}
