<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiConnector;

use App\Core\Controller;
use App\Http\Middleware\RequireLogin;
use App\Http\Support\FrameGuard;
use App\Http\Support\RequestBody;
use App\Http\Templates\ConsentParameters;
use App\Services\AiConnector\ConnectorNotConfigured;
use App\Services\AiConnector\Entities\UserEntity;
use App\Services\AiConnector\OAuthServers;
use App\Services\Auth\User;
use App\Services\Ui\Messages;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use Lsr\Core\Requests\Response;
use Lsr\Inertia\Http\WithInertia;
use Nyholm\Psr7\Response as PsrResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The authorization endpoint with the consent screen. The person is signed in by the `RequireLogin` middleware. The
 * screen posts the original query string back with the decision, and the request is validated again, so nothing the
 * browser sends in the body can widen what was asked for.
 */
final class OAuthAuthorize extends Controller
{
    use WithInertia;

    public function __construct(private readonly OAuthServers $servers) {
    }

    public function show(ServerRequestInterface $request): ResponseInterface {
        try {
            $authorization = $this->validate($request);
        } catch (OAuthServerException $e) {
            return $this->failure($request, $e);
        }
        $user = $this->user($request);
        $locale = Messages::locale($request);
        $text = Messages::group($locale, 'consent');
        $this->title = 'Connect an assistant';
        $parameters = new ConsentParameters($this->params);
        $parameters->clientName = $authorization->getClient()->getName();
        $parameters->appName = $this->getApp()->getAppName();
        $parameters->userName = $user->name;
        $parameters->query = $request->getUri()->getQuery();
        $parameters->scopes = array_values(array_map(
            static fn ($scope): array => ['id' => $scope->getIdentifier(), 'label' => $text[$scope->getIdentifier()] ?? $scope->getIdentifier()],
            $authorization->getScopes(),
        ));
        $parameters->text = $text;

        return FrameGuard::apply($this->inertia('oauth/Consent', $parameters));
    }

    public function decide(ServerRequestInterface $request): ResponseInterface {
        $fields = RequestBody::fields($request);
        try {
            $authorization = $this->validate($request);
            $authorization->setUser(new UserEntity($this->user($request)->id));
            $authorization->setAuthorizationApproved(($fields['decision'] ?? '') === 'approve');
            $response = $this->servers->authorization()->completeAuthorizationRequest($authorization, new PsrResponse());
        } catch (OAuthServerException $e) {
            return $this->failure($request, $e);
        } catch (ConnectorNotConfigured) {
            return FrameGuard::apply(Response::create(503)->withJsonBody(['error' => 'temporarily_unavailable']));
        }

        return $this->leave($request, $response);
    }

    /** The redirect leaves for the assistant's site: an Inertia visit must do it as a full page load. */
    private function leave(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
        $location = $response->getHeaderLine('Location');

        return FrameGuard::apply(
            $request->hasHeader('X-Inertia')
                ? Response::create(409, ['X-Inertia-Location' => $location])
                : Response::create(302, ['Location' => $location]),
        );
    }

    /** @throws OAuthServerException */
    private function validate(ServerRequestInterface $request): AuthorizationRequestInterface {
        // OAuth 2.1: PKCE with S256 only. The server would also accept "plain", so it is refused here.
        $query = $request->getQueryParams();
        if (($query['code_challenge_method'] ?? null) !== 'S256') {
            throw OAuthServerException::invalidRequest('code_challenge_method', 'The code challenge method must be S256.');
        }

        return $this->servers->authorization()->validateAuthorizationRequest(RequestBody::plain($request));
    }

    private function user(ServerRequestInterface $request): User {
        $user = $request->getAttribute(RequireLogin::USER_ATTRIBUTE);
        assert($user instanceof User);

        return $user;
    }

    /** An error that league sends back to the assistant's redirect URI (a denial, for one) travels like an approval. */
    private function failure(ServerRequestInterface $request, OAuthServerException $e): ResponseInterface {
        $response = $e->generateHttpResponse(new PsrResponse());

        return $response->hasHeader('Location') ? $this->leave($request, $response) : FrameGuard::apply($response);
    }
}
