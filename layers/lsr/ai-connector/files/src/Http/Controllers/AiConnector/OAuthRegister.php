<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiConnector;

use App\Core\Controller;
use App\Http\Support\RequestBody;
use App\Services\AiConnector\ClientRegistration;
use Lsr\Core\Requests\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Dynamic client registration (RFC 7591), limited to the redirect domains of the assistants. */
final class OAuthRegister extends Controller
{
    public function __construct(private readonly ClientRegistration $registration) {
    }

    public function register(ServerRequestInterface $request): ResponseInterface {
        $result = $this->registration->register(RequestBody::fields($request));

        return Response::create($result->status, ['Cache-Control' => 'no-store'])->withJsonBody($result->body);
    }
}
