<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Discards a pending change; the product stays as it is.
 *
 * @implements CommandInterface<bool>
 */
final readonly class DiscardPendingChangeCommand implements CommandInterface
{
    public function __construct(
        public Authenticatable $actingUser,
        public int $changeId,
    ) {}
}
