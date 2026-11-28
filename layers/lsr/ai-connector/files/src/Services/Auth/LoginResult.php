<?php

declare(strict_types=1);

namespace App\Services\Auth;

final readonly class LoginResult
{
    private function __construct(
        public LoginStatus $status,
        /** The cookie token of the new login session (Success only). */
        public ?string $token = null,
        public ?User $user = null,
    ) {
    }

    public static function success(string $token, User $user): self {
        return new self(LoginStatus::Success, $token, $user);
    }

    public static function invalid(): self {
        return new self(LoginStatus::InvalidCredentials);
    }

    public static function throttled(): self {
        return new self(LoginStatus::Throttled);
    }
}
