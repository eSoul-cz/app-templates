<?php

declare(strict_types=1);

namespace Tests\Feature\AiConnector;

use App\Domain\AiConnector\AssistantConnectionNotFound;
use App\Domain\CQRS\Command\AiConnector\RevokeAssistantConnectionCommand;
use App\Domain\CQRS\Query\AiConnector\ListAssistantConnectionsQuery;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Esoul\LaravelCqrs\Facades\QueryBus;
use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Passport\Client;

final class ConnectedAssistantsTest extends AiConnectorTestCase
{
    public function test_the_command_refuses_to_revoke_the_connection_of_somebody_else(): void
    {
        $jana = User::factory()->create(['is_admin' => true]);
        $petr = User::factory()->create(['is_admin' => true]);
        $petrToken = $this->connectAssistant($petr, name: 'Claude of Petr');
        $petrClient = Client::query()->sole();

        $this->expectException(AssistantConnectionNotFound::class);

        try {
            CommandBus::dispatch(new RevokeAssistantConnectionCommand($jana, $petr->id, (string) $petrClient->getKey()));
        } finally {
            $this->callTool($petrToken, 'whoami')->assertOk();
        }
    }

    public function test_a_non_admin_may_not_list_everybodys_connections(): void
    {
        $this->expectException(AuthorizationException::class);

        QueryBus::execute(new ListAssistantConnectionsQuery(User::factory()->create(['is_admin' => false]))->everybody());
    }

    public function test_a_connection_is_one_row_however_many_tokens_the_assistant_holds(): void
    {
        $user = User::factory()->create(['is_admin' => true]);
        $this->connectAssistant($user);
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $this->refreshToken, 'client_id' => (string) Client::query()->sole()->getKey()])->assertOk();

        $connections = QueryBus::execute(new ListAssistantConnectionsQuery($user));

        $this->assertCount(1, $connections);
        $this->assertSame(['content:read', 'content:write'], $connections[0]->scopes);
    }
}
