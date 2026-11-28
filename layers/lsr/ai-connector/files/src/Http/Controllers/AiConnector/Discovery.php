<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiConnector;

use App\Core\Controller;
use App\Services\AiConnector\DiscoveryDocuments;
use Lsr\Core\Requests\Response;
use Psr\Http\Message\ResponseInterface;

/** OAuth discovery under /.well-known: protected resource (RFC 9728) and authorization server (RFC 8414) metadata. */
final class Discovery extends Controller
{
    public function __construct(private readonly DiscoveryDocuments $documents) {
    }

    public function protectedResource(): ResponseInterface {
        return Response::create(200, ['Cache-Control' => 'public, max-age=300'])->withJsonBody($this->documents->protectedResource());
    }

    public function authorizationServer(): ResponseInterface {
        return Response::create(200, ['Cache-Control' => 'public, max-age=300'])->withJsonBody($this->documents->authorizationServer());
    }
}
