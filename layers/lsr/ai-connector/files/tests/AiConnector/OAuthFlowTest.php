<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Http\Controllers\AiConnector\OAuthToken;
use App\Services\AiConnector\AiConnectorConfig;
use App\Services\AiConnector\BearerTokenValidator;
use App\Services\AiConnector\ConnectorNotConfigured;
use App\Services\AiConnector\Entities\UserEntity;
use App\Services\AiConnector\OAuthServers;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AiConnector\ConnectorFixture;

#[CoversClass(OAuthServers::class)]
#[CoversClass(OAuthToken::class)]
final class OAuthFlowTest extends TestCase
{
    #[Test]
    public function the_authorization_code_with_pkce_is_exchanged_for_access_and_refresh_tokens(): void {
        $tokens = new ConnectorFixture()->connect();

        self::assertSame('Bearer', $tokens['token_type']);
        self::assertIsString($tokens['access_token']);
        self::assertIsString($tokens['refresh_token']);
        self::assertSame(3600, $tokens['expires_in']);
    }

    #[Test]
    public function pkce_is_required_for_a_public_client(): void {
        $fixture = new ConnectorFixture();
        $client = $fixture->registerClient();
        $request = new ServerRequest('GET', 'https://app.test/oauth/authorize')->withQueryParams([
            'response_type' => 'code',
            'client_id'     => $client['client_id'],
            'redirect_uri'  => ConnectorFixture::REDIRECT,
        ]);

        $this->expectException(OAuthServerException::class);
        $fixture->servers->authorization()->validateAuthorizationRequest($request);
    }

    #[Test]
    public function a_wrong_code_verifier_does_not_yield_a_token(): void {
        $fixture = new ConnectorFixture();
        $client = $fixture->registerClient();
        $challenge = rtrim(strtr(base64_encode(hash('sha256', 'the-real-verifier-of-the-assistant-0123456789', true)), '+/', '-_'), '=');
        $authorization = $fixture->servers->authorization()->validateAuthorizationRequest(
            new ServerRequest('GET', 'https://app.test/oauth/authorize')->withQueryParams([
                'response_type' => 'code', 'client_id' => $client['client_id'], 'redirect_uri' => ConnectorFixture::REDIRECT,
                'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
            ]),
        );
        $authorization->setUser(new UserEntity($fixture->user->id));
        $authorization->setAuthorizationApproved(true);
        $location = $fixture->servers->authorization()->completeAuthorizationRequest($authorization, new Response())->getHeaderLine('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $response = new OAuthToken($fixture->servers)->token($fixture->form('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client['client_id'], 'redirect_uri' => ConnectorFixture::REDIRECT,
            'code' => $query['code'], 'code_verifier' => 'a-different-verifier-that-does-not-match-the-challenge',
        ]));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('invalid_grant', ConnectorFixture::decode($response)['error']);
        self::assertSame([], $fixture->store->accessTokens);
    }

    #[Test]
    public function a_redirect_uri_that_was_not_registered_is_refused(): void {
        $fixture = new ConnectorFixture();
        $client = $fixture->registerClient();
        $request = new ServerRequest('GET', 'https://app.test/oauth/authorize')->withQueryParams([
            'response_type' => 'code', 'client_id' => $client['client_id'], 'redirect_uri' => 'https://claude.ai/other',
            'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256',
        ]);

        $this->expectException(OAuthServerException::class);
        $fixture->servers->authorization()->validateAuthorizationRequest($request);
    }

    #[Test]
    public function the_refresh_token_issues_a_new_pair_and_the_old_refresh_token_is_spent(): void {
        $fixture = new ConnectorFixture();
        $tokens = $fixture->connect();
        $refresh = static fn (string $token): array => ConnectorFixture::decode(
            new OAuthToken($fixture->servers)->token($fixture->form('/oauth/token', [
                'grant_type' => 'refresh_token', 'client_id' => $tokens['client_id'], 'refresh_token' => $token,
            ])),
        );

        $renewed = $refresh((string) $tokens['refresh_token']);
        self::assertIsString($renewed['access_token']);
        self::assertNotSame($tokens['access_token'], $renewed['access_token']);
        self::assertArrayHasKey('error', $refresh((string) $tokens['refresh_token']));
    }

    #[Test]
    public function an_authorization_code_is_single_use(): void {
        $fixture = new ConnectorFixture();
        $issued = $fixture->issueCode();

        self::assertIsString($fixture->exchangeCode($issued)['access_token']);
        self::assertSame('invalid_grant', $fixture->exchangeCode($issued)['error']);
        self::assertCount(1, $fixture->store->accessTokens);
    }

    #[Test]
    public function the_store_lets_only_the_first_claim_of_a_code_or_refresh_token_through(): void {
        $fixture = new ConnectorFixture();
        $tokens = $fixture->connect();
        $refreshId = (string) array_key_first($fixture->store->refreshTokens);
        $codeId = (string) array_key_first($fixture->store->authCodes);

        // A code is spent by the exchange above; a refresh token is claimed by the first ask, before league revokes it.
        self::assertTrue($fixture->store->isAuthCodeRevoked($codeId));
        self::assertFalse($fixture->store->isRefreshTokenRevoked($refreshId));
        self::assertTrue($fixture->store->isRefreshTokenRevoked($refreshId));
        self::assertArrayHasKey('refresh_token', $tokens);
    }

    #[Test]
    public function a_reused_refresh_token_revokes_every_token_of_that_connection_but_not_of_others(): void {
        $fixture = new ConnectorFixture();
        $other = $fixture->users->create('petr@example.test', 'Petr', 'hash');
        $mine = $fixture->connect();
        $theirs = $fixture->connect(user: $other);
        $renewed = $fixture->refresh((string) $mine['client_id'], (string) $mine['refresh_token']);
        self::assertIsString($renewed['access_token']);

        // The spent token comes back (a copy of it was stolen): the renewed pair dies with it.
        self::assertArrayHasKey('error', $fixture->refresh((string) $mine['client_id'], (string) $mine['refresh_token']));

        self::assertSame(401, $fixture->mcp((string) $renewed['access_token'], 'tools/list')->getStatusCode());
        self::assertArrayHasKey('error', $fixture->refresh((string) $mine['client_id'], (string) $renewed['refresh_token']));
        self::assertSame(200, $fixture->mcp((string) $theirs['access_token'], 'tools/list')->getStatusCode());
        self::assertIsString($fixture->refresh((string) $theirs['client_id'], (string) $theirs['refresh_token'])['access_token']);
    }

    #[Test]
    public function the_token_endpoint_does_not_cache(): void {
        $fixture = new ConnectorFixture();

        $response = new OAuthToken($fixture->servers)->token($fixture->form('/oauth/token', ['grant_type' => 'password']));

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function without_key_material_the_servers_refuse_to_start_and_the_token_endpoint_answers_503(): void {
        $fixture = new ConnectorFixture();
        $unconfigured = new OAuthServers(new AiConnectorConfig(true, 'https://app.test'), $fixture->store);

        self::assertSame(503, new OAuthToken($unconfigured)->token($fixture->form('/oauth/token', []))->getStatusCode());
        $this->expectException(ConnectorNotConfigured::class);
        $unconfigured->resource();
    }

    #[Test]
    public function a_forged_or_garbage_bearer_token_is_not_valid(): void {
        $fixture = new ConnectorFixture();
        $validator = new BearerTokenValidator($fixture->servers, $fixture->store, $fixture->users, $fixture->clock);

        self::assertSame(401, $validator->validate('not-a-jwt')->getStatusCode());
        self::assertSame(401, $validator->validate('eyJhbGciOiJSUzI1NiJ9.e30.c2ln')->getStatusCode());
    }
}
