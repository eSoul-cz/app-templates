<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AiConnector\AiConnectorConfig;
use App\Services\AiConnector\RateLimiter;
use Mcp\Server\Authorization\AccessToken;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Limits the MCP requests of one access token per minute (AI_CONNECTOR_RATE_LIMIT). Runs after the bearer check. */
final readonly class McpRateLimit implements MiddlewareInterface
{
    public function __construct(
        private AiConnectorConfig $config,
        private RateLimiter $limiter,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $token = $request->getAttribute(AccessToken::class);
        $tokenId = $token instanceof AccessToken ? $token->getClaim('jti') : null;
        if ( ! is_string($tokenId)) {
            return $handler->handle($request);
        }
        if ($this->limiter->hit('mcp:' . $tokenId) > $this->config->rateLimitPerMinute) {
            return new Response(
                429,
                ['Content-Type' => 'application/json', 'Retry-After' => (string) max(1, $this->limiter->retryAfter())],
                json_encode(['error' => 'rate_limited', 'message' => 'Too many requests. Try again shortly.'], JSON_THROW_ON_ERROR),
            );
        }

        return $handler->handle($request);
    }
}
