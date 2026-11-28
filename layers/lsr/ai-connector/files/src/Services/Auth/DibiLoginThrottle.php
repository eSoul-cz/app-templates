<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Services\Db\Row;
use DateTimeImmutable;
use Lsr\Db\Connection;

final readonly class DibiLoginThrottle implements LoginThrottle
{
    public function __construct(private Connection $db) {
    }

    public function failures(string $key, DateTimeImmutable $since): int {
        $count = $this->db->query(
            'SELECT COUNT(*) FROM login_attempts WHERE throttle_key = %s AND attempted_at >= %s',
            $key,
            Row::format($since),
        )->fetchSingle();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function recordFailure(string $key, DateTimeImmutable $at): void {
        $this->db->query(
            'INSERT INTO login_attempts %v',
            ['throttle_key' => $key, 'attempted_at' => Row::format($at)],
        );
        // Entries older than a day are never read again.
        $this->db->query('DELETE FROM login_attempts WHERE attempted_at < %s', Row::format($at->modify('-1 day')));
    }

    public function clear(string $key): void {
        $this->db->query('DELETE FROM login_attempts WHERE throttle_key = %s', $key);
    }
}
