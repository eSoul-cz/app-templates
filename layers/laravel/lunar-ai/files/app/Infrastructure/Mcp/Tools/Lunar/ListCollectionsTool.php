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
use App\Domain\CQRS\Query\LunarAi\ListCollectionsQuery;

#[Name('list_collections')]
#[Title('List collections')]
#[Description('Lists the collections (id and name) a product can be put in.')]
#[IsReadOnly]
final class ListCollectionsTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentRead;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeView($user);

        if (($refused = $this->unknownArguments($request, [])) instanceof Response) {
            return $refused;
        }

        return Response::structured(['collections' => QueryBus::execute(new ListCollectionsQuery())]);
    }
}
