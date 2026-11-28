<?php

declare(strict_types=1);

namespace App\Domain\Auth;

use RuntimeException;

final class UserAlreadyExists extends RuntimeException
{
    public function __construct(public readonly string $email)
    {
        parent::__construct("A user with the e-mail address {$email} already exists.");
    }
}
