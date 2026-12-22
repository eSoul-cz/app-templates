<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Admin;

use App\Domain\Admin\AdminAccountRefused;
use Esoul\Cqrs\Contracts\CommandInterface;

/**
 * An administrator deletes an account. Throws {@see AdminAccountRefused} for their own account and for the last
 * administrator, and `ModelNotFoundException` for an id that is no account; nothing changes then.
 *
 * @implements CommandInterface<null>
 */
final readonly class DeleteAdminAccountCommand implements CommandInterface
{
    public function __construct(
        public int $id,
        public int $actorId,
    ) {}
}
