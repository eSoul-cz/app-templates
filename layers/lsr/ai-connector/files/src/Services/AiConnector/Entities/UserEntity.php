<?php

declare(strict_types=1);

namespace App\Services\AiConnector\Entities;

use League\OAuth2\Server\Entities\UserEntityInterface;

final readonly class UserEntity implements UserEntityInterface
{
    public function __construct(private int $id) {
    }

    public function getIdentifier(): string {
        return (string) $this->id;
    }
}
