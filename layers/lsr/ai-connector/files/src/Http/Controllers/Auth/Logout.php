<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Controller;
use App\Http\Support\RequestBody;
use App\Services\Auth\Authenticator;
use Lsr\Core\Requests\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class Logout extends Controller
{
    public function __construct(private readonly Authenticator $authenticator) {
    }

    public function submit(ServerRequestInterface $request): ResponseInterface {
        $this->authenticator->logout($request);

        return Response::create(303, ['Location' => '/login'])
            ->withAddedHeader('Set-Cookie', Authenticator::expiredCookie(RequestBody::isSecure($request)));
    }
}
