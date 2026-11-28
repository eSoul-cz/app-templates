<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use App\Services\AiConnector\Entities\AccessTokenEntity;
use App\Services\AiConnector\Entities\AuthCodeEntity;
use App\Services\AiConnector\Entities\ClientEntity;
use App\Services\AiConnector\Entities\RefreshTokenEntity;
use App\Services\AiConnector\Entities\ScopeEntity;
use App\Services\Db\Row;
use DateTimeImmutable;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use Lsr\Db\Connection;
use Psr\Clock\ClockInterface;

final readonly class DibiOAuthStore implements OAuthStore
{
    public function __construct(
        private Connection $db,
        private ClockInterface $clock,
    ) {
    }

    public function registerClient(string $name, array $redirectUris, DateTimeImmutable $at): ClientEntity {
        $id = bin2hex(random_bytes(16));
        $this->db->query(
            'INSERT INTO oauth_clients %v',
            [
                'client_id'     => $id,
                'name'          => $name,
                'redirect_uris' => json_encode($redirectUris, JSON_THROW_ON_ERROR),
                'created_at'    => Row::format($at),
            ],
        );

        return new ClientEntity($id, $name, $redirectUris);
    }

    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface {
        $row = $this->db->query('SELECT client_id, name, redirect_uris FROM oauth_clients WHERE client_id = %s', $clientIdentifier)->fetch();
        $id = $row === null ? '' : Row::string($row, 'client_id');
        if ($row === null || $id === '') {
            return null;
        }
        $uris = json_decode(Row::string($row, 'redirect_uris'), true);

        return new ClientEntity(
            $id,
            Row::string($row, 'name'),
            is_array($uris) ? array_values(array_filter($uris, is_string(...))) : [],
        );
    }

    public function purgeUnusedClients(DateTimeImmutable $registeredBefore): int {
        $this->db->query(
            'DELETE FROM oauth_clients WHERE created_at < %s AND NOT EXISTS (SELECT 1 FROM oauth_access_tokens t WHERE t.client_id = oauth_clients.client_id)',
            Row::format($registeredBefore),
        );

        return $this->db->getAffectedRows();
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool {
        // Public clients only: they authenticate with PKCE (code) or with the refresh token itself.
        return in_array($grantType, ['authorization_code', 'refresh_token'], true) && $this->getClientEntity($clientIdentifier) !== null;
    }

    public function getNewToken(ClientEntityInterface $clientEntity, array $scopes, ?string $userIdentifier = null): AccessTokenEntityInterface {
        $token = new AccessTokenEntity();
        $token->setClient($clientEntity);
        foreach ($scopes as $scope) {
            $token->addScope($scope);
        }
        if ($userIdentifier !== null && $userIdentifier !== '') {
            $token->setUserIdentifier($userIdentifier);
        }

        return $token;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void {
        $this->db->query(
            'INSERT INTO oauth_access_tokens %v',
            [
                'token_id'   => $accessTokenEntity->getIdentifier(),
                'user_id'    => (int) $accessTokenEntity->getUserIdentifier(),
                'client_id'  => $accessTokenEntity->getClient()->getIdentifier(),
                'scopes'     => self::scopeString($accessTokenEntity->getScopes()),
                'revoked'    => 0,
                'created_at' => Row::format($this->clock->now()),
                'expires_at' => Row::format($accessTokenEntity->getExpiryDateTime()),
            ],
        );
    }

    public function revokeAccessToken(string $tokenId): void {
        $this->db->query('UPDATE oauth_access_tokens SET revoked = 1 WHERE token_id = %s', $tokenId);
    }

    public function isAccessTokenRevoked(string $tokenId): bool {
        $revoked = $this->db->query('SELECT revoked FROM oauth_access_tokens WHERE token_id = %s', $tokenId)->fetchSingle();

        return $revoked === null || (int) (is_numeric($revoked) ? $revoked : 1) !== 0;
    }

    public function getNewAuthCode(): AuthCodeEntityInterface {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void {
        $this->db->query(
            'INSERT INTO oauth_auth_codes %v',
            [
                'code_id'    => $authCodeEntity->getIdentifier(),
                'user_id'    => (int) $authCodeEntity->getUserIdentifier(),
                'client_id'  => $authCodeEntity->getClient()->getIdentifier(),
                'scopes'     => self::scopeString($authCodeEntity->getScopes()),
                'revoked'    => 0,
                'expires_at' => Row::format($authCodeEntity->getExpiryDateTime()),
            ],
        );
    }

    public function revokeAuthCode(string $codeId): void {
        $this->db->query('UPDATE oauth_auth_codes SET revoked = 1 WHERE code_id = %s', $codeId);
    }

    /**
     * League asks this once while exchanging a code, so it is also the claim that makes the code single-use: of two
     * parallel exchanges only the one that flips `revoked` from 0 to 1 gets through.
     */
    public function isAuthCodeRevoked(string $codeId): bool {
        $this->db->query('UPDATE oauth_auth_codes SET revoked = 1 WHERE code_id = %s AND revoked = 0', $codeId);

        return $this->db->getAffectedRows() !== 1;
    }

    public function getNewRefreshToken(): RefreshTokenEntityInterface {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void {
        $this->db->query(
            'INSERT INTO oauth_refresh_tokens %v',
            [
                'refresh_id' => $refreshTokenEntity->getIdentifier(),
                'token_id'   => $refreshTokenEntity->getAccessToken()->getIdentifier(),
                'revoked'    => 0,
                'expires_at' => Row::format($refreshTokenEntity->getExpiryDateTime()),
            ],
        );
    }

    public function revokeRefreshToken(string $tokenId): void {
        $this->db->query('UPDATE oauth_refresh_tokens SET revoked = 1 WHERE refresh_id = %s', $tokenId);
    }

    /**
     * League asks this once while refreshing, so it is also the claim that makes a refresh token single-use. A token
     * that is already spent and shows up again was copied (OAuth 2.1 reuse detection): every token of that person and
     * client is revoked, the thief's and the owner's alike, and the person connects again.
     */
    public function isRefreshTokenRevoked(string $tokenId): bool {
        $this->db->query(
            'UPDATE oauth_refresh_tokens r JOIN oauth_access_tokens t ON t.token_id = r.token_id SET r.revoked = 1 WHERE r.refresh_id = %s AND r.revoked = 0 AND t.revoked = 0',
            $tokenId,
        );
        if ($this->db->getAffectedRows() === 1) {
            return false;
        }
        $owner = $this->db->query(
            'SELECT t.user_id, t.client_id FROM oauth_refresh_tokens r JOIN oauth_access_tokens t ON t.token_id = r.token_id WHERE r.refresh_id = %s',
            $tokenId,
        )->fetch();
        if ($owner !== null) {
            $this->revokeConnection((int) Row::string($owner, 'user_id'), Row::string($owner, 'client_id'));
        }

        return true;
    }

    public function getScopeEntityByIdentifier(string $identifier): ?ScopeEntityInterface {
        return $identifier === '' || ConnectorScope::tryFrom($identifier) === null ? null : new ScopeEntity($identifier);
    }

    public function finalizeScopes(array $scopes, string $grantType, ClientEntityInterface $clientEntity, ?string $userIdentifier = null, ?string $authCodeId = null): array {
        return $scopes;
    }

    /** @return list<AssistantConnection> */
    public function connectionsOf(int $userId, DateTimeImmutable $now): array {
        $at = Row::format($now);
        $rows = $this->db->query(
            'SELECT t.client_id, c.name, t.scopes, t.created_at, t.last_used_at, t.token_id
             FROM oauth_access_tokens t JOIN oauth_clients c ON c.client_id = t.client_id
             WHERE t.user_id = %i AND t.revoked = 0 AND (t.expires_at > %s OR EXISTS (
                 SELECT 1 FROM oauth_refresh_tokens r WHERE r.token_id = t.token_id AND r.revoked = 0 AND r.expires_at > %s))
             ORDER BY t.created_at, t.token_id',
            $userId,
            $at,
            $at,
        )->fetchAll();

        /** @var array<string, array{name: string, scopes: array<string, true>, connected: DateTimeImmutable, used: ?DateTimeImmutable}> $byClient */
        $byClient = [];
        foreach ($rows as $row) {
            $clientId = Row::string($row, 'client_id');
            $lastUsed = Row::nullableString($row, 'last_used_at');
            $used = $lastUsed === null ? null : Row::parse($lastUsed);
            $byClient[$clientId] ??= ['name' => Row::string($row, 'name'), 'scopes' => [], 'connected' => Row::date($row, 'created_at'), 'used' => null];
            foreach (explode(' ', Row::string($row, 'scopes')) as $scope) {
                if ($scope !== '') {
                    $byClient[$clientId]['scopes'][$scope] = true;
                }
            }
            if ($used !== null && ($byClient[$clientId]['used'] === null || $used > $byClient[$clientId]['used'])) {
                $byClient[$clientId]['used'] = $used;
            }
        }

        $connections = [];
        foreach ($byClient as $clientId => $data) {
            $connections[] = new AssistantConnection($clientId, $data['name'], array_map(strval(...), array_keys($data['scopes'])), $data['connected'], $data['used']);
        }

        return $connections;
    }

    public function revokeConnection(int $userId, string $clientId): void {
        $this->db->query(
            'UPDATE oauth_refresh_tokens r JOIN oauth_access_tokens t ON t.token_id = r.token_id SET r.revoked = 1 WHERE t.user_id = %i AND t.client_id = %s',
            $userId,
            $clientId,
        );
        $this->db->query('UPDATE oauth_access_tokens SET revoked = 1 WHERE user_id = %i AND client_id = %s', $userId, $clientId);
        $this->db->query('UPDATE oauth_auth_codes SET revoked = 1 WHERE user_id = %i AND client_id = %s', $userId, $clientId);
    }

    public function touchAccessToken(string $tokenId, DateTimeImmutable $at): void {
        $this->db->query('UPDATE oauth_access_tokens SET last_used_at = %s WHERE token_id = %s', Row::format($at), $tokenId);
    }

    /** @param array<ScopeEntityInterface> $scopes */
    private static function scopeString(array $scopes): string {
        return implode(' ', array_map(static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(), $scopes));
    }
}
