<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Admin;

use Esoul\Cqrs\Contracts\CommandInterface;
use SensitiveParameter;

/**
 * An administrator creates an account, an administrator or not, with the password they chose; the password is stored
 * hashed. The e-mail is expected to be unique (the form validates it, the database enforces it).
 *
 * @implements CommandInterface<int>
 */
final readonly class CreateAdminAccountCommand implements CommandInterface
{
    public function __construct(
        public string $name,
        public string $email,
        public bool $administrator,
        #[SensitiveParameter]
        public string $password,
    ) {}
}
