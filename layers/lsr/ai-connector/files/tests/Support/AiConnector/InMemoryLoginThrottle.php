<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Services\Auth\LoginThrottle;
use DateTimeImmutable;

final class InMemoryLoginThrottle implements LoginThrottle
{
    /** @var array<string, list<DateTimeImmutable>> */
    private array $failures = [];

    public function failures(string $key, DateTimeImmutable $since): int {
        return count(array_filter($this->failures[$key] ?? [], static fn (DateTimeImmutable $at): bool => $at >= $since));
    }

    public function recordFailure(string $key, DateTimeImmutable $at): void {
        $this->failures[$key][] = $at;
    }

    public function clear(string $key): void {
        unset($this->failures[$key]);
    }
}
