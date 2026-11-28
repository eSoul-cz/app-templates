<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use Lsr\Db\Connection;
use Psr\Clock\ClockInterface;

/** Fixed one-minute windows in the database, shared by every worker; one atomic upsert per request. */
final readonly class DibiRateLimiter implements RateLimiter
{
    public const int WINDOW = 60;

    public function __construct(
        private Connection $db,
        private ClockInterface $clock,
    ) {
    }

    public function hit(string $key): int {
        $window = $this->windowStart();
        $this->db->query(
            'INSERT INTO ai_rate_limits (limit_key, window_start, hits) VALUES (%s, %i, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
            $key,
            $window,
        );
        $hits = $this->db->query('SELECT hits FROM ai_rate_limits WHERE limit_key = %s AND window_start = %i', $key, $window)->fetchSingle();
        if (random_int(1, 100) === 1) {
            $this->db->query('DELETE FROM ai_rate_limits WHERE window_start < %i', $window - 3600);
        }

        return is_numeric($hits) ? (int) $hits : 1;
    }

    public function retryAfter(): int {
        return $this->windowStart() + self::WINDOW - $this->clock->now()->getTimestamp();
    }

    private function windowStart(): int {
        $now = $this->clock->now()->getTimestamp();

        return $now - ($now % self::WINDOW);
    }
}
