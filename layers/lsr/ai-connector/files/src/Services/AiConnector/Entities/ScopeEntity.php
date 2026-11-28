<?php

declare(strict_types=1);

namespace App\Services\AiConnector\Entities;

use JsonSerializable;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;

final class ScopeEntity implements ScopeEntityInterface, JsonSerializable
{
    use EntityTrait;

    /** @param non-empty-string $identifier */
    public function __construct(string $identifier) {
        $this->identifier = $identifier;
    }

    public function jsonSerialize(): string {
        return $this->getIdentifier();
    }
}
