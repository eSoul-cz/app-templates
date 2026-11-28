<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Http\Controllers\AiConnector\Discovery;
use App\Services\AiConnector\AiConnectorConfig;
use App\Services\AiConnector\DiscoveryDocuments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Discovery::class)]
#[CoversClass(DiscoveryDocuments::class)]
final class DiscoveryTest extends TestCase
{
    #[Test]
    public function the_protected_resource_points_at_the_mcp_url_and_the_authorization_server(): void {
        $controller = new Discovery(new DiscoveryDocuments(new AiConnectorConfig(true, 'https://app.test')));

        $response = $controller->protectedResource();
        $document = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertIsArray($document);
        self::assertSame('https://app.test/mcp', $document['resource']);
        self::assertSame(['https://app.test'], $document['authorization_servers']);
        self::assertSame(['content:read', 'content:write'], $document['scopes_supported']);
    }

    #[Test]
    public function the_authorization_server_advertises_pkce_s256_registration_and_public_clients(): void {
        $controller = new Discovery(new DiscoveryDocuments(new AiConnectorConfig(true, 'https://app.test')));

        $document = json_decode((string) $controller->authorizationServer()->getBody(), true);

        self::assertIsArray($document);
        self::assertSame('https://app.test', $document['issuer']);
        self::assertSame('https://app.test/oauth/authorize', $document['authorization_endpoint']);
        self::assertSame('https://app.test/oauth/token', $document['token_endpoint']);
        self::assertSame('https://app.test/oauth/register', $document['registration_endpoint']);
        self::assertSame(['S256'], $document['code_challenge_methods_supported']);
        self::assertSame(['authorization_code', 'refresh_token'], $document['grant_types_supported']);
        self::assertSame(['none'], $document['token_endpoint_auth_methods_supported']);
    }
}
