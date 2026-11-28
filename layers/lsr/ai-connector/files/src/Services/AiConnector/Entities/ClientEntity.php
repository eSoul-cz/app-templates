<?php

declare(strict_types=1);

namespace App\Services\AiConnector\Entities;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\Traits\ClientTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;

/** A registered assistant. Always a public client: it proves itself with PKCE, there is no client secret to leak. */
final class ClientEntity implements ClientEntityInterface
{
    use ClientTrait;
    use EntityTrait;

    /**
     * @param non-empty-string $identifier
     * @param list<string>     $redirectUris
     */
    public function __construct(string $identifier, string $name, array $redirectUris) {
        $this->identifier = $identifier;
        $this->name = $name;
        $this->redirectUri = $redirectUris;
        $this->isConfidential = false;
    }
}
