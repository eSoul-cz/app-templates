<?php

declare(strict_types=1);

namespace App\Services\Auth;

final readonly class UserCredentials
{
    public function __construct(
        public User $user,
        public string $passwordHash,
    ) {
    }
}
