<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Auth;

use App\Infrastructure\Models\User;
use Esoul\Cqrs\Contracts\CommandInterface;
use SensitiveParameter;

/**
 * Creates a user (self-registration and `php artisan user:create` both go through it). The password is plain text
 * here and hashed by the model cast; `$admin` is set by the console only, never by registration.
 *
 * @implements CommandInterface<User>
 */
final readonly class CreateUserCommand implements CommandInterface
{
    public function __construct(
        public string $name,
        public string $email,
        #[SensitiveParameter]
        public string $password,
        public bool $admin = false,
    ) {}
}
