<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Services\Auth\User;
use App\Services\Auth\UserAlreadyExists;
use App\Services\Auth\UserCredentials;
use App\Services\Auth\UserRepository;

final class InMemoryUsers implements UserRepository
{
    /** @var array<int, UserCredentials> */
    private array $users = [];

    public function findById(int $id): ?User {
        return ($this->users[$id] ?? null)?->user;
    }

    public function findCredentialsByEmail(string $email): ?UserCredentials {
        foreach ($this->users as $credentials) {
            if ($credentials->user->email === mb_strtolower($email)) {
                return $credentials;
            }
        }

        return null;
    }

    public function create(string $email, string $name, string $passwordHash): User {
        if ($this->findCredentialsByEmail($email) !== null) {
            throw new UserAlreadyExists();
        }
        $user = new User(count($this->users) + 1, mb_strtolower($email), $name);
        $this->users[$user->id] = new UserCredentials($user, $passwordHash);

        return $user;
    }

    public function remove(int $id): void {
        unset($this->users[$id]);
    }

    public function hashOf(string $email): ?string {
        return $this->findCredentialsByEmail($email)?->passwordHash;
    }
}
