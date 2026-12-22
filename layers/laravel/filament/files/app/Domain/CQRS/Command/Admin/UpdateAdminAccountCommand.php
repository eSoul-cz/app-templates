<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Admin;

use App\Domain\Admin\AdminAccountRefused;
use Esoul\Cqrs\Contracts\CommandInterface;
use SensitiveParameter;

/**
 * An administrator changes the name, the e-mail and the administrator flag of an account; the password changes only
 * when one is given (null or blank leaves it). Throws {@see AdminAccountRefused} when the change would leave no
 * administrator, and `ModelNotFoundException` for an id that is no account; nothing changes then.
 *
 * @implements CommandInterface<null>
 */
final readonly class UpdateAdminAccountCommand implements CommandInterface
{
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public bool $administrator,
        #[SensitiveParameter]
        public ?string $password = null,
    ) {}
}
