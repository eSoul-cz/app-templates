<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

interface RateLimiter
{
    /** Counts one request of `$key` in the current window and returns how many that window now holds. */
    public function hit(string $key): int;

    /** Seconds until the current window ends. */
    public function retryAfter(): int;
}
