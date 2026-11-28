<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\AiConnector;

use App\Application\Dto\AiConnector\AssistantConnection;
use App\Domain\AiConnector\AssistantConnectionNotFound;
use App\Domain\CQRS\Command\AiConnector\RevokeAssistantConnectionCommand;
use App\Domain\CQRS\Query\AiConnector\ListAssistantConnectionsQuery;
use App\Infrastructure\Http\Controllers\Controller;
use App\Infrastructure\Models\User;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Esoul\LaravelCqrs\Facades\QueryBus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Connected assistants": the Claude or ChatGPT connections of the signed-in user, which they can end at once. Whoever
 * passes the gate `manage-ai-connections` can also list and end everybody's. Every rule (own versus all, who may revoke) is
 * enforced by the query and the command, not by this controller.
 */
final class ConnectedAssistantsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $mayManageAll = Gate::forUser($user)->allows(config()->string('ai-connector.manage_gate'));
        $everybody = $mayManageAll && $request->boolean('everybody');

        $connections = QueryBus::execute(new ListAssistantConnectionsQuery($user)->everybody($everybody));

        return Inertia::render('ai-connector/ConnectedAssistants', [
            'connections' => array_map(static fn (AssistantConnection $connection): array => [
                'key' => $connection->key(),
                'clientId' => $connection->clientId,
                'clientName' => $connection->clientName,
                'userId' => $connection->userId,
                'userName' => $connection->userName,
                'scopes' => $connection->scopes,
                'connectedAt' => $connection->connectedAt->format('Y-m-d H:i'),
                'lastUsedAt' => $connection->lastUsedAt?->format('Y-m-d H:i'),
            ], $connections),
            'mayManageAll' => $mayManageAll,
            'everybody' => $everybody,
            'connectorUrl' => url(config()->string('ai-connector.path')),
            'labels' => trans('ai-connector.page'),
        ]);
    }

    public function revoke(Request $request, int $userId, string $clientId): RedirectResponse
    {
        try {
            CommandBus::dispatch(new RevokeAssistantConnectionCommand($this->user($request), $userId, $clientId));
        } catch (AssistantConnectionNotFound) {
            return back()->with('status', __('ai-connector.page.not_found'));
        }

        return back()->with('status', __('ai-connector.page.revoked'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
