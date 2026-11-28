<?php

declare(strict_types=1);

namespace App\Http\Controllers\AiConnector;

use App\Core\Controller;
use App\Http\Middleware\RequireLogin;
use App\Http\Support\FrameGuard;
use App\Http\Support\RequestBody;
use App\Http\Templates\ConnectionsParameters;
use App\Services\AiConnector\AssistantConnection;
use App\Services\AiConnector\OAuthStore;
use App\Services\Auth\User;
use App\Services\Ui\Messages;
use Lsr\Core\Requests\Response;
use Lsr\Inertia\Http\WithInertia;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** "Connected assistants": a person lists and revokes their own connections. Revoking ends access and refresh tokens. */
final class Connections extends Controller
{
    use WithInertia;

    public function __construct(
        private readonly OAuthStore $store,
        private readonly ClockInterface $clock,
    ) {
    }

    public function show(ServerRequestInterface $request): ResponseInterface {
        $user = $this->user($request);
        $this->title = 'Connected assistants';
        $parameters = new ConnectionsParameters($this->params);
        $parameters->userName = $user->name;
        $parameters->connections = array_map(
            static fn (AssistantConnection $connection): array => [
                'clientId'    => $connection->clientId,
                'name'        => $connection->name,
                'scopes'      => $connection->scopes,
                'connectedAt' => $connection->connectedAt->format(DATE_ATOM),
                'lastUsedAt'  => $connection->lastUsedAt?->format(DATE_ATOM),
            ],
            $this->store->connectionsOf($user->id, $this->clock->now()),
        );
        $parameters->text = Messages::group(Messages::locale($request), 'connections');

        return FrameGuard::apply($this->inertia('settings/Assistants', $parameters));
    }

    public function revoke(ServerRequestInterface $request): ResponseInterface {
        $clientId = RequestBody::fields($request)['client_id'] ?? null;
        if (is_string($clientId) && $clientId !== '') {
            // Always the signed-in person's own connection: the user id comes from the session, never from the request.
            $this->store->revokeConnection($this->user($request)->id, $clientId);
        }

        return Response::create(303, ['Location' => '/settings/assistants']);
    }

    private function user(ServerRequestInterface $request): User {
        $user = $request->getAttribute(RequireLogin::USER_ATTRIBUTE);
        assert($user instanceof User);

        return $user;
    }
}
