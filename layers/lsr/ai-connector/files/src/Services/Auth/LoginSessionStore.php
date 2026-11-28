<?php

declare(strict_types=1);

namespace App\Services\Auth;

use DateTimeImmutable;

/** Server-side login sessions. Only the SHA-256 of the cookie token is stored, so a database leak does not sign anyone in. */
interface LoginSessionStore
{
    public function create(int $userId, string $tokenHash, DateTimeImmutable $expiresAt): void;

    /** The user id of a session that exists and has not expired at `$now`. */
    public function findUserId(string $tokenHash, DateTimeImmutable $now): ?int;

    public function revoke(string $tokenHash): void;
}
