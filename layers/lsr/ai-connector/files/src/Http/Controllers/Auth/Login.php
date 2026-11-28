<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Controller;
use App\Http\Support\RequestBody;
use App\Http\Templates\LoginParameters;
use App\Services\Auth\Authenticator;
use App\Services\Auth\LoginStatus;
use App\Services\Auth\SafeRedirect;
use App\Services\Ui\Messages;
use Lsr\Core\Requests\Response;
use Lsr\Inertia\Http\WithInertia;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Sign-in with an e-mail and a password. A failed attempt redirects back with an error code, so the page is a plain GET. */
final class Login extends Controller
{
    use WithInertia;

    public function __construct(private readonly Authenticator $authenticator) {
    }

    public function show(ServerRequestInterface $request): ResponseInterface {
        $query = $request->getQueryParams();
        $next = SafeRedirect::local(is_string($query['next'] ?? null) ? $query['next'] : null);
        if ($this->authenticator->userFromRequest($request) !== null) {
            return Response::create(302, ['Location' => $next]);
        }
        $error = $query['error'] ?? '';
        $this->title = 'Sign in';
        $parameters = new LoginParameters($this->params);
        $parameters->next = $next;
        $parameters->error = in_array($error, ['invalid', 'throttled'], true) ? (string) $error : '';
        $parameters->text = Messages::group(Messages::locale($request), 'login');

        return $this->inertia('Login', $parameters);
    }

    public function submit(ServerRequestInterface $request): ResponseInterface {
        $fields = RequestBody::fields($request);
        $email = is_string($fields['email'] ?? null) ? $fields['email'] : '';
        $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
        $next = SafeRedirect::local(is_string($fields['next'] ?? null) ? $fields['next'] : null);
        $serverParams = $request->getServerParams();
        $ip = is_string($serverParams['REMOTE_ADDR'] ?? null) ? $serverParams['REMOTE_ADDR'] : 'unknown';

        $result = $this->authenticator->attempt($email, $password, $ip);
        if ($result->status !== LoginStatus::Success || $result->token === null) {
            $error = $result->status === LoginStatus::Throttled ? 'throttled' : 'invalid';

            return Response::create(303, ['Location' => '/login?error=' . $error . '&next=' . rawurlencode($next)]);
        }

        return Response::create(303, ['Location' => $next])
            ->withAddedHeader('Set-Cookie', Authenticator::cookie($result->token, RequestBody::isSecure($request)));
    }
}
