<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Services\Auth\LoginSessionStore;
use DateTimeImmutable;

final class InMemoryLoginSessions implements LoginSessionStore
{
    /** @var array<string, array{int, DateTimeImmutable}> */
    public array $sessions = [];

    public function create(int $userId, string $tokenHash, DateTimeImmutable $expiresAt): void {
        $this->sessions[$tokenHash] = [$userId, $expiresAt];
    }

    public function findUserId(string $tokenHash, DateTimeImmutable $now): ?int {
        $session = $this->sessions[$tokenHash] ?? null;

        return $session !== null && $session[1] > $now ? $session[0] : null;
    }

    public function revoke(string $tokenHash): void {
        unset($this->sessions[$tokenHash]);
    }
}
