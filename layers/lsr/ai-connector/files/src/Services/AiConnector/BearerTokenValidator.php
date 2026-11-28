<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use App\Services\Auth\UserRepository;
use League\OAuth2\Server\Exception\OAuthServerException;
use Mcp\Server\Authorization\AccessToken;
use Mcp\Server\Transport\Http\OAuth\AuthorizationResult;
use Mcp\Server\Transport\Http\OAuth\AuthorizationTokenValidatorInterface;
use Nyholm\Psr7\ServerRequest;
use Psr\Clock\ClockInterface;

/**
 * Checks a bearer token for the MCP endpoint: the signature, the expiry and the revocation (through the OAuth store), and
 * that the person who authorised it still exists. The claims the tools need are the user id (`sub`), the client and the
 * token id (`jti`).
 */
final readonly class BearerTokenValidator implements AuthorizationTokenValidatorInterface
{
    public function __construct(
        private OAuthServers $servers,
        private OAuthStore $store,
        private UserRepository $users,
        private ClockInterface $clock,
    ) {
    }

    public function validate(string $accessToken): AuthorizationResult {
        try {
            $request = $this->servers->resource()->validateAuthenticatedRequest(
                new ServerRequest('POST', '/', ['Authorization' => 'Bearer ' . $accessToken]),
            );
        } catch (OAuthServerException) {
            return AuthorizationResult::unauthorized('invalid_token', 'The access token is invalid, expired or revoked.');
        } catch (ConnectorNotConfigured) {
            return AuthorizationResult::unavailable();
        }

        $userId = $request->getAttribute('oauth_user_id');
        $tokenId = $request->getAttribute('oauth_access_token_id');
        $clientId = $request->getAttribute('oauth_client_id');
        $scopes = $request->getAttribute('oauth_scopes');
        if ( ! is_string($userId) || ! is_string($tokenId) || ! is_string($clientId) || ! is_array($scopes) || $this->users->findById((int) $userId) === null) {
            return AuthorizationResult::unauthorized('invalid_token', 'The access token is invalid, expired or revoked.');
        }

        $this->store->touchAccessToken($tokenId, $this->clock->now());

        return AuthorizationResult::allow(new AccessToken(
            array_values(array_filter($scopes, is_string(...))),
            ['sub' => $userId, 'client_id' => $clientId, 'jti' => $tokenId],
        ));
    }
}
