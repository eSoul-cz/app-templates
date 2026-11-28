<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use App\Domain\LunarAi\PendingChangeStatus;
use Esoul\Cqrs\Contracts\QueryInterface;

/**
 * Proposed changes by status, newest first.
 *
 * @implements QueryInterface<list<array<string, mixed>>>
 */
final readonly class ListPendingChangesQuery implements QueryInterface
{
    public function __construct(public PendingChangeStatus $status = PendingChangeStatus::Pending, public int $limit = 50) {}
}
