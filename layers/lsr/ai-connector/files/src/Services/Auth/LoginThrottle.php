<?php

declare(strict_types=1);

namespace App\Services\Auth;

use DateTimeImmutable;

interface LoginThrottle
{
    /** Failed attempts recorded for `$key` since `$since`. */
    public function failures(string $key, DateTimeImmutable $since): int;

    public function recordFailure(string $key, DateTimeImmutable $at): void;

    public function clear(string $key): void;
}
