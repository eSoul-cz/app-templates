<?php

declare(strict_types=1);

namespace App\Services\Auth;

/** A signed-in person. Never carries the password hash. */
final readonly class User
{
    public function __construct(
        public int $id,
        public string $email,
        public string $name,
    ) {
    }
}
