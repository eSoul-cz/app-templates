<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use App\Services\AiConnector\Entities\ClientEntity;
use DateTimeImmutable;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;

/**
 * Everything the OAuth server persists, behind one seam (the repositories `league/oauth2-server` asks for, plus
 * registration and the revocation page). An unknown token or code counts as revoked.
 */
interface OAuthStore extends AccessTokenRepositoryInterface, AuthCodeRepositoryInterface, ClientRepositoryInterface, RefreshTokenRepositoryInterface, ScopeRepositoryInterface
{
    /** @param list<string> $redirectUris */
    public function registerClient(string $name, array $redirectUris, DateTimeImmutable $at): ClientEntity;

    /** Deletes clients registered before `$registeredBefore` that never got a token (abandoned or spam registrations); returns how many. */
    public function purgeUnusedClients(DateTimeImmutable $registeredBefore): int;

    /**
     * Active connections of a person: a not revoked access token that is still valid or can still be refreshed.
     *
     * @return list<AssistantConnection>
     */
    public function connectionsOf(int $userId, DateTimeImmutable $now): array;

    /** Revokes every access token, refresh token and unused code of this person for this client; only the person's own. */
    public function revokeConnection(int $userId, string $clientId): void;

    public function touchAccessToken(string $tokenId, DateTimeImmutable $at): void;
}
