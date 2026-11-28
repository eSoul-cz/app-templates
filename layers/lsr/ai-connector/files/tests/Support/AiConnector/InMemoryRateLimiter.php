<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Services\AiConnector\RateLimiter;

final class InMemoryRateLimiter implements RateLimiter
{
    /** @var array<string, int> */
    private array $hits = [];

    public function hit(string $key): int {
        return $this->hits[$key] = ($this->hits[$key] ?? 0) + 1;
    }

    public function retryAfter(): int {
        return 42;
    }
}
