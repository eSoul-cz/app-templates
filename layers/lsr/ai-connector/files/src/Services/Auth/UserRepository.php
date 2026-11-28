<?php

declare(strict_types=1);

namespace App\Services\Auth;

interface UserRepository
{
    public function findById(int $id): ?User;

    /** E-mail addresses are compared case-insensitively. */
    public function findCredentialsByEmail(string $email): ?UserCredentials;

    /** @throws UserAlreadyExists when the e-mail address is taken */
    public function create(string $email, string $name, string $passwordHash): User;
}
