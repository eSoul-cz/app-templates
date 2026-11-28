<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Http\Controllers\AiConnector\Mcp;
use App\Mcp\ConnectorTool;
use App\Mcp\McpEndpoint;
use App\Mcp\Tools\WhoamiTool;
use App\Services\AiConnector\ArgumentRedactor;
use App\Services\AiConnector\ToolCallStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Tests\Support\AiConnector\ConnectorFixture;
use Tests\Support\AiConnector\WriteTool;

#[CoversClass(McpEndpoint::class)]
#[CoversClass(Mcp::class)]
#[CoversClass(WhoamiTool::class)]
#[CoversClass(ConnectorTool::class)]
final class McpAccessTest extends TestCase
{
    protected function setUp(): void {
        WriteTool::$executions = 0;
    }

    private const array INITIALIZE = ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']];

    #[Test]
    public function a_request_without_a_token_gets_401_and_the_resource_metadata_url(): void {
        $response = new ConnectorFixture()->mcp(null, 'initialize', self::INITIALIZE);

        self::assertSame(401, $response->getStatusCode());
        self::assertStringStartsWith('Bearer', $response->getHeaderLine('WWW-Authenticate'));
        self::assertStringContainsString('resource_metadata="https://app.test/.well-known/oauth-protected-resource/mcp"', $response->getHeaderLine('WWW-Authenticate'));
    }

    #[Test]
    public function an_invalid_token_gets_401_with_invalid_token(): void {
        $response = new ConnectorFixture()->mcp('garbage', 'initialize', self::INITIALIZE);

        self::assertSame(401, $response->getStatusCode());
        self::assertStringContainsString('error="invalid_token"', $response->getHeaderLine('WWW-Authenticate'));
        self::assertStringContainsString('resource_metadata=', $response->getHeaderLine('WWW-Authenticate'));
    }

    #[Test]
    public function a_request_for_another_host_is_refused_before_authentication(): void {
        $fixture = new ConnectorFixture();
        $request = $fixture->json('POST', '/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => self::INITIALIZE])
            ->withHeader('Host', 'evil.example');

        self::assertGreaterThanOrEqual(400, $fixture->endpoint()->handle($request)->getStatusCode());
        self::assertNotSame(401, $fixture->endpoint()->handle($request)->getStatusCode());
    }

    #[Test]
    public function a_token_initializes_the_session_and_lists_whoami(): void {
        $fixture = new ConnectorFixture();
        $token = (string) $fixture->connect()['access_token'];

        $init = ConnectorFixture::decode($fixture->mcp($token, 'initialize', self::INITIALIZE));
        $tools = ConnectorFixture::decode($fixture->mcp($token, 'tools/list', null, 2));

        self::assertSame('2.0', $init['jsonrpc']);
        self::assertArrayHasKey('result', $init);
        $names = array_column($tools['result']['tools'] ?? [], 'name');
        self::assertSame(['whoami'], $names);
    }

    #[Test]
    public function whoami_returns_the_signed_in_person_and_is_audited(): void {
        $fixture = new ConnectorFixture();
        $tokens = $fixture->connect();

        $result = ConnectorFixture::decode($fixture->mcp((string) $tokens['access_token'], 'tools/call', ['name' => 'whoami', 'arguments' => new stdClass()], 3));

        self::assertArrayNotHasKey('error', $result);
        self::assertFalse($result['result']['isError'] ?? false);
        $text = (string) ($result['result']['content'][0]['text'] ?? '');
        self::assertStringContainsString('jana@example.test', $text);
        self::assertCount(1, $fixture->audit->records);
        $record = $fixture->audit->records[0];
        self::assertSame($fixture->user->id, $record->userId);
        self::assertSame($tokens['client_id'], $record->clientId);
        self::assertSame('whoami', $record->tool);
        self::assertSame(ToolCallStatus::Succeeded, $record->status);
    }

    #[Test]
    public function a_tool_needing_a_scope_the_token_lacks_is_refused_and_audited_as_denied(): void {
        $fixture = new ConnectorFixture([static fn (ConnectorFixture $f): ConnectorTool => new WriteTool($f)]);
        $token = (string) $fixture->connect(['content:read'])['access_token'];

        $result = ConnectorFixture::decode($fixture->mcp($token, 'tools/call', ['name' => 'change_something', 'arguments' => ['note' => 'x']]));

        self::assertTrue($result['result']['isError'] ?? false);
        self::assertStringContainsString('content:write', (string) ($result['result']['content'][0]['text'] ?? ''));
        self::assertCount(1, $fixture->audit->records);
        self::assertSame(ToolCallStatus::Denied, $fixture->audit->records[0]->status);
        self::assertSame(0, WriteTool::$executions);
    }

    #[Test]
    public function a_token_with_the_scope_runs_the_tool(): void {
        $fixture = new ConnectorFixture([static fn (ConnectorFixture $f): ConnectorTool => new WriteTool($f)]);
        $token = (string) $fixture->connect()['access_token'];

        $result = ConnectorFixture::decode($fixture->mcp($token, 'tools/call', ['name' => 'change_something', 'arguments' => ['note' => 'x']]));

        self::assertFalse($result['result']['isError'] ?? false);
        self::assertSame(1, WriteTool::$executions);
        self::assertSame(ToolCallStatus::Succeeded, $fixture->audit->records[0]->status);
    }

    #[Test]
    public function the_authorization_hook_refuses_what_the_person_may_not_do(): void {
        $fixture = new ConnectorFixture([static fn (ConnectorFixture $f): ConnectorTool => new WriteTool($f)]);
        $token = (string) $fixture->connect()['access_token'];

        $result = ConnectorFixture::decode($fixture->mcp($token, 'tools/call', ['name' => 'change_something', 'arguments' => ['note' => 'forbidden']]));

        self::assertTrue($result['result']['isError'] ?? false);
        self::assertSame(0, WriteTool::$executions);
        self::assertSame(ToolCallStatus::Denied, $fixture->audit->records[0]->status);
    }

    #[Test]
    public function arguments_are_redacted_in_the_audit_log(): void {
        $fixture = new ConnectorFixture([static fn (ConnectorFixture $f): ConnectorTool => new WriteTool($f)]);
        $token = (string) $fixture->connect()['access_token'];

        $fixture->mcp($token, 'tools/call', ['name' => 'change_something', 'arguments' => ['note' => str_repeat('a', 500), 'password' => 'hunter2']]);

        $arguments = $fixture->audit->records[0]->arguments;
        self::assertSame(ArgumentRedactor::REDACTED, $arguments['password']);
        self::assertIsString($arguments['note']);
        self::assertLessThan(260, strlen($arguments['note']));
        self::assertStringNotContainsString('hunter2', json_encode($arguments, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_failing_tool_is_audited_as_failed_and_the_error_is_not_swallowed(): void {
        $fixture = new ConnectorFixture([static fn (ConnectorFixture $f): ConnectorTool => new WriteTool($f)]);
        $token = (string) $fixture->connect()['access_token'];

        $result = ConnectorFixture::decode($fixture->mcp($token, 'tools/call', ['name' => 'change_something', 'arguments' => ['note' => 'boom']]));

        self::assertTrue(isset($result['error']) || ($result['result']['isError'] ?? false));
        self::assertSame(ToolCallStatus::Failed, $fixture->audit->records[0]->status);
    }

    #[Test]
    public function a_revoked_connection_stops_working_at_once(): void {
        $fixture = new ConnectorFixture();
        $tokens = $fixture->connect();
        self::assertSame(200, $fixture->mcp((string) $tokens['access_token'], 'tools/list')->getStatusCode());

        $fixture->store->revokeConnection($fixture->user->id, (string) $tokens['client_id']);

        self::assertSame(401, $fixture->mcp((string) $tokens['access_token'], 'tools/list')->getStatusCode());
    }

    #[Test]
    public function the_token_of_a_deleted_person_is_not_valid(): void {
        $fixture = new ConnectorFixture();
        $tokens = $fixture->connect();

        $fixture->users->remove($fixture->user->id);

        self::assertSame(401, $fixture->mcp((string) $tokens['access_token'], 'tools/list')->getStatusCode());
    }

    #[Test]
    public function requests_over_the_limit_get_429_with_retry_after(): void {
        $fixture = new ConnectorFixture(rateLimit: 2);
        $token = (string) $fixture->connect()['access_token'];

        self::assertSame(200, $fixture->mcp($token, 'tools/list')->getStatusCode());
        self::assertSame(200, $fixture->mcp($token, 'tools/list')->getStatusCode());
        $limited = $fixture->mcp($token, 'tools/list');

        self::assertSame(429, $limited->getStatusCode());
        self::assertSame('42', $limited->getHeaderLine('Retry-After'));
    }

    #[Test]
    public function the_limit_is_per_token(): void {
        $fixture = new ConnectorFixture(rateLimit: 1);
        $first = (string) $fixture->connect()['access_token'];
        $second = (string) $fixture->connect()['access_token'];

        self::assertSame(200, $fixture->mcp($first, 'tools/list')->getStatusCode());
        self::assertSame(429, $fixture->mcp($first, 'tools/list')->getStatusCode());
        self::assertSame(200, $fixture->mcp($second, 'tools/list')->getStatusCode());
    }
}
