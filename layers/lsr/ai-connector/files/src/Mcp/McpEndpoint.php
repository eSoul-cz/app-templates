<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Http\Middleware\McpRateLimit;
use App\Services\AiConnector\AiConnectorConfig;
use App\Services\AiConnector\BearerTokenValidator;
use App\Services\AiConnector\ConnectorScope;
use Mcp\Server;
use Mcp\Server\Transport\Http\Middleware\AuthorizationMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\Http\OAuth\ProtectedResourceMetadata;
use Mcp\Server\Transport\StreamableHttpTransport;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The remote MCP server (Streamable HTTP, official `mcp/sdk`). The request goes through the Host and Origin check, the
 * bearer check (401 with `WWW-Authenticate: Bearer resource_metadata="..."`) and the rate limit before the SDK sees it.
 * No MCP session store is configured, so the server is stateless: any RoadRunner worker can answer any request.
 */
final readonly class McpEndpoint
{
    /** @param iterable<ConnectorTool> $tools */
    public function __construct(
        private AiConnectorConfig $config,
        private BearerTokenValidator $validator,
        private McpRateLimit $rateLimit,
        private iterable $tools,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface {
        $builder = Server::builder()->setServerInfo('Application connector', '1.0.0');
        foreach ($this->tools as $tool) {
            $builder->addTool([$tool, '__invoke'], $tool->name(), description: $tool->description());
        }
        $server = $builder->build();

        $factory = new Psr17Factory();
        $host = parse_url($this->config->baseUrl, PHP_URL_HOST);
        $transport = new StreamableHttpTransport(
            $request,
            $factory,
            $factory,
            null,
            [
                new DnsRebindingProtectionMiddleware(
                    [is_string($host) ? $host : 'localhost'],
                    array_map(static fn (string $domain): string => 'https://' . $domain, $this->config->redirectDomains),
                ),
                new AuthorizationMiddleware(
                    $this->validator,
                    new ProtectedResourceMetadata($this->config->mcpUrl(), [$this->config->baseUrl], ConnectorScope::values()),
                    null,
                    $factory,
                    $factory,
                ),
                $this->rateLimit,
            ],
        );
        $response = $server->run($transport);
        assert($response instanceof ResponseInterface);

        return $response;
    }
}
