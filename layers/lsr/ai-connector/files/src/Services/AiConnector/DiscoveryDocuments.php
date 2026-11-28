<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

/** The OAuth discovery documents: protected resource metadata (RFC 9728) and authorization server metadata (RFC 8414). */
final readonly class DiscoveryDocuments
{
    public function __construct(private AiConnectorConfig $config) {
    }

    /** @return array<string, mixed> */
    public function protectedResource(): array {
        return [
            'resource'                 => $this->config->mcpUrl(),
            'authorization_servers'    => [$this->config->baseUrl],
            'scopes_supported'         => ConnectorScope::values(),
            'bearer_methods_supported' => ['header'],
        ];
    }

    /** @return array<string, mixed> */
    public function authorizationServer(): array {
        return [
            'issuer'                                => $this->config->baseUrl,
            'authorization_endpoint'                => $this->config->baseUrl . '/oauth/authorize',
            'token_endpoint'                        => $this->config->baseUrl . '/oauth/token',
            'registration_endpoint'                 => $this->config->baseUrl . '/oauth/register',
            'response_types_supported'              => ['code'],
            'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported'      => ['S256'],
            'scopes_supported'                      => ConnectorScope::values(),
            'token_endpoint_auth_methods_supported' => ['none'],
        ];
    }
}
