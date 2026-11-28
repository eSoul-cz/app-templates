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
use App\Domain\CQRS\Query\LunarAi\GetProductQuery;

#[Name('get_product')]
#[Title('Get a product')]
#[Description('Returns one product: texts, SEO, collections, variants with SKU, price (minor units) and stock, images and the change waiting for approval, if any. What it shows as the product is what the shop has now.')]
#[IsReadOnly]
final class GetProductTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->description('Id of the product, from list_products.')->required(),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentRead;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeView($user);

        if (($refused = $this->unknownArguments($request, ['product_id'])) instanceof Response) {
            return $refused;
        }

        $arguments = $request->validate(['product_id' => ['required', 'integer']]);
        $product = QueryBus::execute(new GetProductQuery((int) $arguments['product_id']));

        return $product === null ? Response::error('There is no product with this id.') : Response::structured($product);
    }
}
