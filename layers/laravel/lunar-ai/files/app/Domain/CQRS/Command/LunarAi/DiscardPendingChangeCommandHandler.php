<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use App\Domain\LunarAi\InvalidProductChange;
use App\Domain\LunarAi\PendingChangeStatus;
use App\Domain\Providers\LunarAiServiceProvider;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Gate;
use LogicException;

#[HandlesCommand(DiscardPendingChangeCommand::class)]
final readonly class DiscardPendingChangeCommandHandler implements CommandHandlerInterface
{
    public function __construct(private ConnectionInterface $db, private Filesystems $disks) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidProductChange
     */
    public function handle(CommandInterface $command): bool
    {
        if ( ! $command instanceof DiscardPendingChangeCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        if ( ! Gate::forUser($command->actingUser)->allows(LunarAiServiceProvider::APPROVE_ABILITY)) {
            throw new AuthorizationException('Only staff who manage the catalogue decide a change of an assistant.');
        }

        $paths = $this->db->transaction(function () use ($command): array {
            $change = AiPendingChange::query()->lockForUpdate()->find($command->changeId);

            if ($change === null || $change->status !== PendingChangeStatus::Pending) {
                throw new InvalidProductChange(['This change is not waiting for a decision.']);
            }

            $images = $change->payload['images'] ?? [];
            $change->forceFill(['status' => PendingChangeStatus::Discarded, 'decided_by_id' => $command->actingUser->getAuthIdentifier(), 'decided_at' => now()])->save();

            return array_values(array_filter(array_map(
                static fn (mixed $image): ?string => is_array($image) && is_string($image['name'] ?? null) ? StoreProductImageCommandHandler::PENDING_DIRECTORY . '/' . $image['name'] : null,
                is_array($images) ? $images : [],
            )));
        });

        $this->disks->disk('local')->delete($paths);

        return true;
    }
}
