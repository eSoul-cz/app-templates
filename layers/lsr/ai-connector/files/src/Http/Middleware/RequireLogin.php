<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Auth\Authenticator;
use App\Services\Auth\SafeRedirect;
use Lsr\Core\Requests\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Lets only a signed-in person through; the `user` request attribute then holds the `App\Services\Auth\User`. */
final readonly class RequireLogin implements MiddlewareInterface
{
    public const string USER_ATTRIBUTE = 'user';

    public function __construct(private Authenticator $authenticator) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
        $user = $this->authenticator->userFromRequest($request);
        if ($user === null) {
            $uri = $request->getUri();
            $target = SafeRedirect::local($uri->getPath() . ($uri->getQuery() === '' ? '' : '?' . $uri->getQuery()));
            // A visit made by the Inertia client must leave through a full page load, not an XHR that follows a redirect.
            $login = '/login?next=' . rawurlencode($target);

            return $request->hasHeader('X-Inertia')
                ? Response::create(409, ['X-Inertia-Location' => $login])
                : Response::create(302, ['Location' => $login]);
        }

        return $handler->handle($request->withAttribute(self::USER_ATTRIBUTE, $user));
    }
}
