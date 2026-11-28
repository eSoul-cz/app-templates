<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Services\Db\Row;
use Dibi\DriverException;
use Lsr\Db\Connection;
use Psr\Clock\ClockInterface;

final readonly class DibiUserRepository implements UserRepository
{
    public function __construct(
        private Connection $db,
        private ClockInterface $clock,
    ) {
    }

    public function findById(int $id): ?User {
        $row = $this->db->query('SELECT id_user, email, name FROM users WHERE id_user = %i', $id)->fetch();

        return $row === null ? null : new User(Row::int($row, 'id_user'), Row::string($row, 'email'), Row::string($row, 'name'));
    }

    public function findCredentialsByEmail(string $email): ?UserCredentials {
        $row = $this->db->query('SELECT id_user, email, name, password_hash FROM users WHERE email = %s', mb_strtolower($email))->fetch();

        return $row === null ? null : new UserCredentials(
            new User(Row::int($row, 'id_user'), Row::string($row, 'email'), Row::string($row, 'name')),
            Row::string($row, 'password_hash'),
        );
    }

    public function create(string $email, string $name, string $passwordHash): User {
        try {
            $this->db->query(
                'INSERT INTO users %v',
                [
                    'email'         => mb_strtolower($email),
                    'name'          => $name,
                    'password_hash' => $passwordHash,
                    'created_at'    => Row::format($this->clock->now()),
                ],
            );
        } catch (DriverException $e) {
            // 1062: duplicate entry on the unique e-mail key.
            if ($e->getCode() === 1062) {
                throw new UserAlreadyExists('A user with this e-mail address already exists.', 0, $e);
            }
            throw $e;
        }

        return new User($this->db->getInsertId(), mb_strtolower($email), $name);
    }
}
