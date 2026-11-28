<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiConnector;

use App\Core\Controller;
use App\Http\Support\RequestBody;
use App\Mcp\McpEndpoint;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** `/mcp`: the remote MCP server. Authentication, the Origin check and the rate limit are inside `McpEndpoint`. */
final class Mcp extends Controller
{
    public function __construct(private readonly McpEndpoint $endpoint) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface {
        return $this->endpoint->handle(RequestBody::plain($request));
    }
}
