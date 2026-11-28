<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use DateInterval;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\ResourceServer;

/**
 * The `league/oauth2-server` servers of this application: authorization code with PKCE (public clients must send a
 * challenge) and refresh tokens. Built on first use and only when the key material exists. They hold configuration and
 * repositories only, never per-request state, so one instance serves every request of the worker.
 */
final class OAuthServers
{
    private ?AuthorizationServer $authorization = null;
    private ?ResourceServer $resource = null;

    public function __construct(
        private readonly AiConnectorConfig $config,
        private readonly OAuthStore $store,
    ) {
    }

    public function authorization(): AuthorizationServer {
        $this->assertConfigured();
        if ($this->authorization === null) {
            $server = new AuthorizationServer($this->store, $this->store, $this->store, $this->config->privateKey, $this->config->encryptionKey);
            $server->setDefaultScope(ConnectorScope::ContentRead->value);
            $accessTtl = new DateInterval($this->config->accessTokenTtl);
            $refreshTtl = new DateInterval($this->config->refreshTokenTtl);

            $codeGrant = new AuthCodeGrant($this->store, $this->store, new DateInterval('PT10M'));
            $codeGrant->setRefreshTokenTTL($refreshTtl);
            $server->enableGrantType($codeGrant, $accessTtl);

            $refreshGrant = new RefreshTokenGrant($this->store);
            $refreshGrant->setRefreshTokenTTL($refreshTtl);
            $server->enableGrantType($refreshGrant, $accessTtl);

            $this->authorization = $server;
        }

        return $this->authorization;
    }

    public function resource(): ResourceServer {
        $this->assertConfigured();

        return $this->resource ??= new ResourceServer($this->store, $this->config->publicKey);
    }

    private function assertConfigured(): void {
        if ( ! $this->config->hasKeys()) {
            throw new ConnectorNotConfigured('AI_CONNECTOR_PRIVATE_KEY, AI_CONNECTOR_PUBLIC_KEY and AI_CONNECTOR_ENCRYPTION_KEY (at least 32 characters) must be set.');
        }
    }
}
