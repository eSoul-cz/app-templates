<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Http\Middleware\EnsureAiConnectorEnabled;
use App\Services\AiConnector\AiConnectorConfig;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\AiConnector\RecordingHandler;

#[CoversClass(EnsureAiConnectorEnabled::class)]
#[CoversClass(AiConnectorConfig::class)]
final class SwitchTest extends TestCase
{
    #[Test]
    public function every_route_answers_404_while_the_switch_is_off(): void {
        $handler = new RecordingHandler();
        $middleware = new EnsureAiConnectorEnabled(new AiConnectorConfig(false, 'https://app.test'));

        $response = $middleware->process(new ServerRequest('GET', '/mcp'), $handler);

        self::assertSame(404, $response->getStatusCode());
        self::assertFalse($handler->reached);
    }

    #[Test]
    public function the_request_passes_when_the_switch_is_on(): void {
        $handler = new RecordingHandler();
        $middleware = new EnsureAiConnectorEnabled(new AiConnectorConfig(true, 'https://app.test'));

        self::assertSame(200, $middleware->process(new ServerRequest('GET', '/mcp'), $handler)->getStatusCode());
        self::assertTrue($handler->reached);
    }

    #[Test]
    public function the_switch_is_off_by_default(): void {
        self::assertFalse(AiConnectorConfig::fromEnvironment([])->enabled);
        self::assertFalse(AiConnectorConfig::fromEnvironment(['AI_CONNECTOR_ENABLED' => 'false'])->enabled);
        self::assertTrue(AiConnectorConfig::fromEnvironment(['AI_CONNECTOR_ENABLED' => 'true'])->enabled);
    }

    #[Test]
    public function the_default_redirect_domains_are_the_known_assistants_and_can_be_changed(): void {
        self::assertSame(AiConnectorConfig::DEFAULT_REDIRECT_DOMAINS, AiConnectorConfig::fromEnvironment([])->redirectDomains);
        self::assertSame(['example.com', 'b.test'], AiConnectorConfig::fromEnvironment(['AI_CONNECTOR_REDIRECT_DOMAINS' => ' Example.com, b.test ,'])->redirectDomains);
    }

    /** The route file is the one place that wires the switch; a route added outside the guarded groups would stay reachable. */
    #[Test]
    public function every_connector_route_is_registered_on_a_group_behind_the_switch(): void {
        $routes = (string) file_get_contents(ROOT . 'routes/30-ai-connector.php');

        self::assertDoesNotMatchRegularExpression('/\$this->(get|post|put|patch|delete)\(/', $routes);
        preg_match_all("/\\\$(\w+) = \\\$this->group\('\/'\)->middlewareAll\('ai-connector'/", $routes, $groups);
        self::assertCount(2, $groups[1]);
        preg_match_all('/^\$(\w+)->(get|post|delete)\(/m', $routes, $registered);
        self::assertNotEmpty($registered[1]);
        self::assertSame([], array_diff($registered[1], $groups[1]));
    }
}
