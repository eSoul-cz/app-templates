<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Http\Controllers\AiConnector\Connections;
use App\Http\Controllers\AiConnector\OAuthToken;
use App\Http\Middleware\RequireLogin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AiConnector\ConnectorFixture;

#[CoversClass(Connections::class)]
final class ConnectionsTest extends TestCase
{
    #[Test]
    public function a_person_sees_only_their_own_connections(): void {
        $fixture = new ConnectorFixture();
        $other = $fixture->users->create('petr@example.test', 'Petr', 'hash');
        $mine = $fixture->connect();
        $fixture->connect(user: $other);

        $connections = $fixture->store->connectionsOf($fixture->user->id, $fixture->clock->now());

        self::assertCount(1, $connections);
        self::assertSame($mine['client_id'], $connections[0]->clientId);
        self::assertSame('Claude', $connections[0]->name);
        self::assertSame(['content:read', 'content:write'], $connections[0]->scopes);
    }

    #[Test]
    public function revoking_ends_the_access_token_and_the_refresh_token(): void {
        $fixture = new ConnectorFixture();
        $tokens = $fixture->connect();
        $controller = new Connections($fixture->store, $fixture->clock);

        $response = $controller->revoke(
            $fixture->form('/settings/assistants/revoke', ['client_id' => $tokens['client_id']])->withAttribute(RequireLogin::USER_ATTRIBUTE, $fixture->user),
        );

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/settings/assistants', $response->getHeaderLine('Location'));
        self::assertSame([], $fixture->store->connectionsOf($fixture->user->id, $fixture->clock->now()));
        self::assertSame(401, $fixture->mcp((string) $tokens['access_token'], 'tools/list')->getStatusCode());
        $refresh = OAuthToken::class;
        $result = ConnectorFixture::decode(new $refresh($fixture->servers)->token($fixture->form('/oauth/token', [
            'grant_type' => 'refresh_token', 'client_id' => $tokens['client_id'], 'refresh_token' => $tokens['refresh_token'],
        ])));
        self::assertArrayHasKey('error', $result);
        self::assertArrayNotHasKey('access_token', $result);
    }

    #[Test]
    public function a_person_cannot_revoke_the_connection_of_another(): void {
        $fixture = new ConnectorFixture();
        $other = $fixture->users->create('petr@example.test', 'Petr', 'hash');
        $mine = $fixture->connect();
        $controller = new Connections($fixture->store, $fixture->clock);

        $controller->revoke($fixture->form('/settings/assistants/revoke', ['client_id' => $mine['client_id']])->withAttribute(RequireLogin::USER_ATTRIBUTE, $other));

        self::assertCount(1, $fixture->store->connectionsOf($fixture->user->id, $fixture->clock->now()));
        self::assertSame(200, $fixture->mcp((string) $mine['access_token'], 'tools/list')->getStatusCode());
    }

    #[Test]
    public function a_connection_whose_access_token_expired_stays_listed_while_it_can_be_refreshed(): void {
        $fixture = new ConnectorFixture();
        $fixture->connect();

        $fixture->clock->advance('+2 hours');

        self::assertCount(1, $fixture->store->connectionsOf($fixture->user->id, $fixture->clock->now()));
        $fixture->clock->advance('+31 days');
        self::assertCount(0, $fixture->store->connectionsOf($fixture->user->id, $fixture->clock->now()));
    }
}
