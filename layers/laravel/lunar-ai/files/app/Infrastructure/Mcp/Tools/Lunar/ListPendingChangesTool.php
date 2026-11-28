<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp\Tools\Lunar;

use App\Domain\AiConnector\ConnectorScope;
use App\Domain\LunarAi\InvalidProductChange;
use App\Infrastructure\Models\Staff;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Esoul\LaravelCqrs\Facades\QueryBus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use App\Domain\CQRS\Query\LunarAi\ListPendingChangesQuery;
use App\Domain\LunarAi\PendingChangeStatus;

#[Name('list_pending_changes')]
#[Title('List changes waiting for approval')]
#[Description('Lists the changes an assistant proposed (default: those waiting for a person; or applied, discarded), newest first, with the old and the new values. An assistant cannot approve them.')]
#[IsReadOnly]
final class ListPendingChangesTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['pending', 'applied', 'discarded'])->description('Default pending.'),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentRead;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeView($user);

        if (($refused = $this->unknownArguments($request, ['status'])) instanceof Response) {
            return $refused;
        }

        $arguments = $request->validate(['status' => ['sometimes', 'string', 'in:pending,applied,discarded']]);

        return Response::structured(['changes' => QueryBus::execute(new ListPendingChangesQuery(PendingChangeStatus::from(is_string($arguments['status'] ?? null) ? $arguments['status'] : 'pending')))]);
    }
}
