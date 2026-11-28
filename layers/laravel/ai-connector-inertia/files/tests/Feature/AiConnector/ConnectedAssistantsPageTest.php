<?php

declare(strict_types=1);

namespace Tests\Feature\AiConnector;

use App\Infrastructure\Models\User;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;

final class ConnectedAssistantsPageTest extends AiConnectorTestCase
{
    public function test_revoking_a_connection_kills_the_access_token_and_the_refresh_token_at_once(): void
    {
        $user = User::factory()->create();
        $token = $this->connectAssistant($user);
        $refreshToken = $this->refreshToken;
        $clientId = (string) Client::query()->sole()->getKey();
        $this->callTool($token, 'whoami')->assertOk();

        $this->actingAs($user)->get('/connected-assistants')->assertInertia(
            fn (AssertableInertia $page) => $page->component('ai-connector/ConnectedAssistants')->has('connections', 1)->where('connections.0.key', "{$user->id}:{$clientId}"),
        );

        $this->actingAs($user)->delete("/connected-assistants/{$user->id}/{$clientId}")->assertRedirect()->assertSessionHas('status', __('ai-connector.page.revoked'));

        $this->callTool($token, 'whoami')->assertUnauthorized();
        $this->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken, 'client_id' => $clientId])->assertStatus(400);
        $this->actingAs($user)->get('/connected-assistants')->assertInertia(fn (AssertableInertia $page) => $page->has('connections', 0));
    }

    public function test_an_admin_lists_and_revokes_the_connections_of_everybody(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $other = User::factory()->create();
        $otherToken = $this->connectAssistant($other, name: 'Claude of the other');
        $client = Client::query()->sole();
        $key = "{$other->id}:{$client->getKey()}";

        $this->actingAs($admin)->get('/connected-assistants')->assertInertia(
            fn (AssertableInertia $page) => $page->where('mayManageAll', true)->where('everybody', false)->has('connections', 0),
        );
        $this->actingAs($admin)->get('/connected-assistants?everybody=1')->assertInertia(
            fn (AssertableInertia $page) => $page->where('everybody', true)->where('connections.0.key', $key)->where('connections.0.userName', $other->name),
        );

        $this->actingAs($admin)->delete("/connected-assistants/{$other->id}/{$client->getKey()}")->assertRedirect();

        $this->callTool($otherToken, 'whoami')->assertUnauthorized();
    }

    public function test_the_page_renders_for_any_signed_in_user_with_the_connector_address_and_the_core_strings(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/connected-assistants')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('connectorUrl', url('/mcp'))
                ->where('mayManageAll', false)
                ->where('labels.title', __('ai-connector.page.title')),
        );
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get('/connected-assistants')->assertRedirect('/login');
        $this->delete('/connected-assistants/1/abc')->assertRedirect('/login');
    }

    public function test_a_user_without_the_admin_flag_cannot_list_everybody(): void
    {
        $jana = User::factory()->create();
        $petr = User::factory()->create();
        $this->connectAssistant($petr, name: 'Claude of Petr');

        $this->actingAs($jana)->get('/connected-assistants?everybody=1')->assertInertia(
            fn (AssertableInertia $page) => $page->where('everybody', false)->where('mayManageAll', false)->has('connections', 0),
        );
    }

    public function test_a_user_revokes_only_their_own_connections(): void
    {
        $jana = User::factory()->create();
        $petr = User::factory()->create();
        $janaToken = $this->connectAssistant($jana, name: 'Claude of Jana');
        $petrToken = $this->connectAssistant($petr, name: 'Claude of Petr');
        $petrClient = Client::query()->where('name', 'Claude of Petr')->sole();

        $this->actingAs($jana)->delete("/connected-assistants/{$petr->id}/{$petrClient->getKey()}")
            ->assertRedirect()
            ->assertSessionHas('status', __('ai-connector.page.not_found'));

        // Petr's connection is untouched, Jana's too.
        $this->callTool($petrToken, 'whoami')->assertOk();
        $this->callTool($janaToken, 'whoami')->assertOk();
    }

    public function test_the_page_does_not_exist_while_the_connector_is_switched_off(): void
    {
        config()->set('ai-connector.enabled', false);

        $this->actingAs(User::factory()->create())->get('/connected-assistants')->assertNotFound();
    }

    public function test_the_account_page_links_to_the_page_only_while_the_connector_is_on(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/account')->assertInertia(fn (AssertableInertia $page) => $page->where('connectedAssistantsUrl', url('/connected-assistants')));

        config()->set('ai-connector.enabled', false);

        $this->actingAs($user)->get('/account')->assertInertia(fn (AssertableInertia $page) => $page->where('connectedAssistantsUrl', null));
    }
}
