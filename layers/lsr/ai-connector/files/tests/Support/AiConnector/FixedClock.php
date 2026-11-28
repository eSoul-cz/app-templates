<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class FixedClock implements ClockInterface
{
    public function __construct(private DateTimeImmutable $now = new DateTimeImmutable('2026-11-28 10:00:00 UTC')) {
    }

    public function now(): DateTimeImmutable {
        return $this->now;
    }

    public function advance(string $modifier): void {
        $this->now = $this->now->modify($modifier);
    }
}
