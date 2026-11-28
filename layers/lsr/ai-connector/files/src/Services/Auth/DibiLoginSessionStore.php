<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Services\Db\Row;
use DateTimeImmutable;
use Lsr\Db\Connection;
use Psr\Clock\ClockInterface;

final readonly class DibiLoginSessionStore implements LoginSessionStore
{
    public function __construct(
        private Connection $db,
        private ClockInterface $clock,
    ) {
    }

    public function create(int $userId, string $tokenHash, DateTimeImmutable $expiresAt): void {
        $this->db->query(
            'INSERT INTO login_sessions %v',
            [
                'user_id'    => $userId,
                'token_hash' => $tokenHash,
                'created_at' => Row::format($this->clock->now()),
                'expires_at' => Row::format($expiresAt),
            ],
        );
        // Expired sessions are only dead weight; the table is purged as new ones are written.
        $this->db->query('DELETE FROM login_sessions WHERE expires_at < %s', Row::format($this->clock->now()));
    }

    public function findUserId(string $tokenHash, DateTimeImmutable $now): ?int {
        $row = $this->db->query(
            'SELECT user_id FROM login_sessions WHERE token_hash = %s AND expires_at > %s',
            $tokenHash,
            Row::format($now),
        )->fetch();

        return $row === null ? null : Row::int($row, 'user_id');
    }

    public function revoke(string $tokenHash): void {
        $this->db->query('DELETE FROM login_sessions WHERE token_hash = %s', $tokenHash);
    }
}
