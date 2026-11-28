<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\AiConnector\AiConnectorConfig;
use Lsr\Core\Requests\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The global switch AI_CONNECTOR_ENABLED: while it is off every connector route answers 404 as if it did not exist. */
final readonly class EnsureAiConnectorEnabled implements MiddlewareInterface
{
    public function __construct(private AiConnectorConfig $config) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        if ( ! $this->config->enabled) {
            return Response::create(404)->withJsonBody(['message' => 'Not Found']);
        }

        return $handler->handle($request);
    }
}
