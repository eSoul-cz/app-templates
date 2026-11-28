<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Http\Middleware\RequireLogin;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The inner handler of a middleware test: remembers that it was reached and the person the request carried. */
final class RecordingHandler implements RequestHandlerInterface
{
    public bool $reached = false;
    public mixed $user = null;

    public function handle(ServerRequestInterface $request): ResponseInterface {
        $this->reached = true;
        $this->user = $request->getAttribute(RequireLogin::USER_ATTRIBUTE);

        return new Response();
    }
}
