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
use App\Domain\CQRS\Query\LunarAi\ListProductsQuery;

#[Name('list_products')]
#[Title('List products')]
#[Description('Lists products (id, name, status, number of variants, whether a change waits for approval), 20 on a page; search finds a name or SKU.')]
#[IsReadOnly]
final class ListProductsTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Part of a name or SKU.'),
            'page' => $schema->integer()->description('Page, from 1.'),
            'per_page' => $schema->integer()->description('1 to 50, default 20.'),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentRead;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeView($user);

        if (($refused = $this->unknownArguments($request, ['search', 'page', 'per_page'])) instanceof Response) {
            return $refused;
        }

        $arguments = $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:50']]);
        $search = $arguments['search'] ?? null;

        return Response::structured(QueryBus::execute(new ListProductsQuery(is_string($search) ? $search : null, (int) ($arguments['page'] ?? 1), (int) ($arguments['per_page'] ?? 20))));
    }
}
