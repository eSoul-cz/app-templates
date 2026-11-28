<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Applies a pending change to the product in one transaction and records who approved it. Human only: there is no tool for it.
 *
 * @implements CommandInterface<bool>
 */
final readonly class ApplyPendingChangeCommand implements CommandInterface
{
    public function __construct(
        public Authenticatable $actingUser,
        public int $changeId,
    ) {}
}
