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
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use App\Domain\CQRS\Command\LunarAi\ProposeProductChangeCommand;

#[Name('propose_stock_change')]
#[Title('Propose a stock change')]
#[Description('Proposes a new absolute stock (a whole number, 0 or more) for variants of a product. The change waits for approval with the old and the new value; the stock in the shop does not change until a person approves it.')]
#[IsDestructive(false)]
#[IsIdempotent]
final class ProposeStockChangeTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->description('Id of the product, from list_products.')->required(),
            'stock' => $schema->array()->items($schema->object(['variant_id' => $schema->integer()->required(), 'stock' => $schema->integer()->description('The new stock, 0 or more.')->required()]))->description('One entry per variant.')->required(),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentWrite;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeEdit($user);

        if (($refused = $this->unknownArguments($request, ['product_id', 'stock'])) instanceof Response) {
            return $refused;
        }

        $a = $request->validate([
            'product_id' => ['required', 'integer'],
            'stock' => ['required', 'array', 'min:1', 'max:100'],
            'stock.*.variant_id' => ['required', 'integer'],
            'stock.*.stock' => ['required', 'integer', 'min:0'],
        ]);
        $stock = [];

        foreach ((array) $a['stock'] as $row) {
            $row = (array) $row;
            $stock[] = ['variant_id' => (int) $row['variant_id'], 'stock' => (int) $row['stock']];
        }

        try {
            $result = CommandBus::dispatch(new ProposeProductChangeCommand(authorId: (int) $user->getKey(), productId: (int) $a['product_id'], stock: $stock));
        } catch (InvalidProductChange $invalid) {
            return $this->refused($invalid->problems, 'The change was not saved');
        }

        return Response::structured([...$result, 'note' => $result['changed']
            ? 'Saved as a change waiting for approval in the admin; the shop is unchanged until a person approves it.'
            : 'Nothing differs from what the shop has, so nothing is waiting.']);
    }
}
