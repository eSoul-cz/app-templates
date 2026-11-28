<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiConnector;

use App\Core\Controller;
use App\Http\Support\RequestBody;
use App\Services\AiConnector\ConnectorNotConfigured;
use App\Services\AiConnector\OAuthServers;
use League\OAuth2\Server\Exception\OAuthServerException;
use Lsr\Core\Requests\Response;
use Nyholm\Psr7\Response as PsrResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** The token endpoint: authorization code (with the PKCE verifier) and refresh token grants. */
final class OAuthToken extends Controller
{
    public function __construct(private readonly OAuthServers $servers) {
    }

    public function token(ServerRequestInterface $request): ResponseInterface {
        try {
            return $this->servers->authorization()->respondToAccessTokenRequest(RequestBody::plain($request), new PsrResponse())
                ->withHeader('Cache-Control', 'no-store');
        } catch (OAuthServerException $e) {
            return $e->generateHttpResponse(new PsrResponse())->withHeader('Cache-Control', 'no-store');
        } catch (ConnectorNotConfigured) {
            return Response::create(503)->withJsonBody(['error' => 'temporarily_unavailable']);
        }
    }
}
