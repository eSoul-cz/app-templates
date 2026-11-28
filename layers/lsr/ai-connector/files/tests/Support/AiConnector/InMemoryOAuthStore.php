<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Services\AiConnector\AssistantConnection;
use App\Services\AiConnector\ConnectorScope;
use App\Services\AiConnector\Entities\AccessTokenEntity;
use App\Services\AiConnector\Entities\AuthCodeEntity;
use App\Services\AiConnector\Entities\ClientEntity;
use App\Services\AiConnector\Entities\RefreshTokenEntity;
use App\Services\AiConnector\Entities\ScopeEntity;
use App\Services\AiConnector\OAuthStore;
use DateTimeImmutable;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;

/** The OAuth store in memory, with the same revocation semantics as the database one: an unknown id counts as revoked. */
final class InMemoryOAuthStore implements OAuthStore
{
    /** @var array<string, ClientEntity> */
    public array $clients = [];
    /** @var array<string, array{user: string, client: string, scopes: list<string>, revoked: bool, expires: DateTimeImmutable, used: ?DateTimeImmutable, created: DateTimeImmutable}> */
    public array $accessTokens = [];
    /** @var array<string, array{user: string, client: string, revoked: bool}> */
    public array $authCodes = [];
    /** @var array<string, array{token: string, revoked: bool, expires: DateTimeImmutable}> */
    public array $refreshTokens = [];

    /** @var array<string, DateTimeImmutable> */
    private array $registered = [];

    public function __construct(private readonly FixedClock $clock) {
    }

    public function registerClient(string $name, array $redirectUris, DateTimeImmutable $at): ClientEntity {
        $client = new ClientEntity(bin2hex(random_bytes(8)), $name, $redirectUris);
        $this->clients[$client->getIdentifier()] = $client;
        $this->registered[$client->getIdentifier()] = $at;

        return $client;
    }

    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface {
        return $this->clients[$clientIdentifier] ?? null;
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool {
        return in_array($grantType, ['authorization_code', 'refresh_token'], true) && isset($this->clients[$clientIdentifier]);
    }

    public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, ?string $userIdentifier = null): AccessTokenEntityInterface {
        $token = new AccessTokenEntity();
        $token->setClient($clientEntity);
        foreach ($scopes as $scope) {
            $token->addScope($scope);
        }
        if ($userIdentifier !== null) {
            $token->setUserIdentifier($userIdentifier);
        }

        return $token;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void {
        $this->accessTokens[$accessTokenEntity->getIdentifier()] = [
            'user'    => (string) $accessTokenEntity->getUserIdentifier(),
            'client'  => $accessTokenEntity->getClient()->getIdentifier(),
            'scopes'  => array_map(static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(), $accessTokenEntity->getScopes()),
            'revoked' => false,
            'expires' => $accessTokenEntity->getExpiryDateTime(),
            'used'    => null,
            'created' => $this->clock->now(),
        ];
    }

    public function revokeAccessToken(string $tokenId): void {
        if (isset($this->accessTokens[$tokenId])) {
            $this->accessTokens[$tokenId]['revoked'] = true;
        }
    }

    public function isAccessTokenRevoked(string $tokenId): bool {
        return ($this->accessTokens[$tokenId]['revoked'] ?? true) === true;
    }

    public function getNewAuthCode(): AuthCodeEntityInterface {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void {
        $this->authCodes[$authCodeEntity->getIdentifier()] = [
            'user'    => (string) $authCodeEntity->getUserIdentifier(),
            'client'  => $authCodeEntity->getClient()->getIdentifier(),
            'revoked' => false,
        ];
    }

    public function revokeAuthCode(string $codeId): void {
        if (isset($this->authCodes[$codeId])) {
            $this->authCodes[$codeId]['revoked'] = true;
        }
    }

    /** Like the database store: asking is the claim, so the second exchange of a code finds it spent. */
    public function isAuthCodeRevoked(string $codeId): bool {
        if (($this->authCodes[$codeId]['revoked'] ?? true) === true) {
            return true;
        }
        $this->authCodes[$codeId]['revoked'] = true;

        return false;
    }

    public function getNewRefreshToken(): RefreshTokenEntityInterface {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void {
        $this->refreshTokens[$refreshTokenEntity->getIdentifier()] = [
            'token'   => $refreshTokenEntity->getAccessToken()->getIdentifier(),
            'revoked' => false,
            'expires' => $refreshTokenEntity->getExpiryDateTime(),
        ];
    }

    public function revokeRefreshToken(string $tokenId): void {
        if (isset($this->refreshTokens[$tokenId])) {
            $this->refreshTokens[$tokenId]['revoked'] = true;
        }
    }

    /** Like the database store: asking is the claim, and a spent token that comes back revokes the whole family. */
    public function isRefreshTokenRevoked(string $tokenId): bool {
        $refresh = $this->refreshTokens[$tokenId] ?? null;
        if ($refresh === null) {
            return true;
        }
        if ( ! $refresh['revoked'] && ! $this->isAccessTokenRevoked($refresh['token'])) {
            $this->refreshTokens[$tokenId]['revoked'] = true;

            return false;
        }
        $access = $this->accessTokens[$refresh['token']] ?? null;
        if ($access !== null) {
            $this->revokeConnection((int) $access['user'], $access['client']);
        }

        return true;
    }

    public function purgeUnusedClients(DateTimeImmutable $registeredBefore): int {
        $purged = 0;
        $used = array_column($this->accessTokens, 'client');
        foreach ($this->clients as $id => $client) {
            if (($this->registered[$id] ?? $registeredBefore) < $registeredBefore && ! in_array($id, $used, true)) {
                unset($this->clients[$id], $this->registered[$id]);
                $purged++;
            }
        }

        return $purged;
    }

    public function getScopeEntityByIdentifier(string $identifier): ?ScopeEntityInterface {
        return $identifier === "" || ConnectorScope::tryFrom($identifier) === null ? null : new ScopeEntity($identifier);
    }

    public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, ?string $userIdentifier = null, ?string $authCodeId = null): array {
        return $scopes;
    }

    /** @return list<AssistantConnection> */
    public function connectionsOf(int $userId, DateTimeImmutable $now): array {
        $connections = [];
        foreach ($this->accessTokens as $id => $token) {
            $refreshable = array_filter($this->refreshTokens, static fn (array $r): bool => $r['token'] === $id && ! $r['revoked'] && $r['expires'] > $now) !== [];
            if ($token['user'] !== (string) $userId || $token['revoked'] || ($token['expires'] <= $now && ! $refreshable)) {
                continue;
            }
            $client = $this->clients[$token['client']];
            $connections[$token['client']] = new AssistantConnection($token['client'], $client->getName(), $token['scopes'], $token['created'], $token['used']);
        }

        return array_values($connections);
    }

    public function revokeConnection(int $userId, string $clientId): void {
        foreach ($this->accessTokens as $id => $token) {
            if ($token['user'] === (string) $userId && $token['client'] === $clientId) {
                $this->accessTokens[$id]['revoked'] = true;
                foreach ($this->refreshTokens as $refreshId => $refresh) {
                    if ($refresh['token'] === $id) {
                        $this->refreshTokens[$refreshId]['revoked'] = true;
                    }
                }
            }
        }
        foreach ($this->authCodes as $id => $code) {
            if ($code['user'] === (string) $userId && $code['client'] === $clientId) {
                $this->authCodes[$id]['revoked'] = true;
            }
        }
    }

    public function touchAccessToken(string $tokenId, DateTimeImmutable $at): void {
        if (isset($this->accessTokens[$tokenId])) {
            $this->accessTokens[$tokenId]['used'] = $at;
        }
    }
}
