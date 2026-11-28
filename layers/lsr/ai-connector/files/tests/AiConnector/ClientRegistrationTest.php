<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Services\AiConnector\AiConnectorConfig;
use App\Services\AiConnector\ClientRegistration;
use App\Services\AiConnector\RedirectPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AiConnector\FixedClock;
use Tests\Support\AiConnector\InMemoryOAuthStore;

#[CoversClass(ClientRegistration::class)]
#[CoversClass(RedirectPolicy::class)]
final class ClientRegistrationTest extends TestCase
{
    private InMemoryOAuthStore $store;
    private ClientRegistration $registration;

    protected function setUp(): void {
        $clock = new FixedClock();
        $this->store = new InMemoryOAuthStore($clock);
        $this->registration = new ClientRegistration(new AiConnectorConfig(true, 'https://app.test'), $this->store, $clock);
    }

    #[Test]
    public function an_assistant_on_an_allowed_domain_is_registered_as_a_public_client(): void {
        $result = $this->registration->register([
            'client_name'   => 'Claude',
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
            'grant_types'   => ['authorization_code', 'refresh_token'],
        ]);

        self::assertSame(201, $result->status);
        self::assertSame('none', $result->body['token_endpoint_auth_method']);
        self::assertSame('Claude', $result->body['client_name']);
        self::assertSame('content:read content:write', $result->body['scope']);
        self::assertArrayHasKey((string) $result->body['client_id'], $this->store->clients);
        self::assertArrayNotHasKey('client_secret', $result->body);
    }

    /** @return iterable<string, array{string}> */
    public static function allowedRedirects(): iterable {
        yield 'claude.ai' => ['https://claude.ai/api/mcp/auth_callback'];
        yield 'subdomain' => ['https://www.chatgpt.com/connector_platform_oauth_redirect'];
        yield 'chat.openai.com' => ['https://chat.openai.com/aip/g-1/oauth/callback'];
        yield 'upper case host' => ['https://Claude.AI/cb'];
    }

    #[Test]
    #[DataProvider('allowedRedirects')]
    public function allowed_redirects_are_accepted(string $uri): void {
        self::assertSame(201, $this->registration->register(['redirect_uris' => [$uri]])->status);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedRedirects(): iterable {
        yield 'another domain' => ['https://evil.example/cb'];
        yield 'suffix trick' => ['https://claude.ai.evil.example/cb'];
        yield 'prefix trick' => ['https://notclaude.ai/cb'];
        yield 'userinfo trick' => ['https://claude.ai@evil.example/cb'];
        yield 'plain http' => ['http://claude.ai/cb'];
        yield 'localhost' => ['http://localhost:8080/cb'];
        yield 'custom scheme' => ['myapp://claude.ai/cb'];
        yield 'port' => ['https://claude.ai:8443/cb'];
        yield 'fragment' => ['https://claude.ai/cb#x'];
        yield 'backslash' => ['https://claude.ai\\@evil.example/cb'];
        yield 'not a url' => ['claude.ai'];
    }

    #[Test]
    #[DataProvider('refusedRedirects')]
    public function other_redirects_are_refused_and_nothing_is_stored(string $uri): void {
        $result = $this->registration->register(['redirect_uris' => ['https://claude.ai/cb', $uri]]);

        self::assertSame(400, $result->status);
        self::assertSame('invalid_redirect_uri', $result->body['error']);
        self::assertSame([], $this->store->clients);
    }

    #[Test]
    public function the_domain_list_comes_from_the_configuration(): void {
        $registration = new ClientRegistration(new AiConnectorConfig(true, 'https://app.test', ['example.test']), $this->store, new FixedClock());

        self::assertSame(400, $registration->register(['redirect_uris' => ['https://claude.ai/cb']])->status);
        self::assertSame(201, $registration->register(['redirect_uris' => ['https://example.test/cb']])->status);
    }

    #[Test]
    public function redirect_uris_are_required(): void {
        self::assertSame('invalid_redirect_uri', $this->registration->register([])->body['error']);
        self::assertSame('invalid_redirect_uri', $this->registration->register(['redirect_uris' => 'https://claude.ai/cb'])->body['error']);
        self::assertSame('invalid_redirect_uri', $this->registration->register(['redirect_uris' => []])->body['error']);
    }

    #[Test]
    public function only_public_clients_with_the_authorization_code_grant_are_supported(): void {
        $uris = ['redirect_uris' => ['https://claude.ai/cb']];

        self::assertSame('invalid_client_metadata', $this->registration->register($uris + ['token_endpoint_auth_method' => 'client_secret_post'])->body['error']);
        self::assertSame('invalid_client_metadata', $this->registration->register($uris + ['grant_types' => ['client_credentials']])->body['error']);
        self::assertSame('invalid_client_metadata', $this->registration->register($uris + ['response_types' => ['token']])->body['error']);
        self::assertSame('invalid_client_metadata', $this->registration->register($uris + ['scope' => 'content:read admin'])->body['error']);
        self::assertSame('invalid_client_metadata', $this->registration->register($uris + ['client_name' => str_repeat('x', 121)])->body['error']);
    }
}
