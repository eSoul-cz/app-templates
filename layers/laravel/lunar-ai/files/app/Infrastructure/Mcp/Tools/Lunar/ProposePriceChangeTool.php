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

#[Name('propose_price_change')]
#[Title('Propose a price change')]
#[Description('Proposes new prices for variants of a product, in minor units of the currency (e.g. 19900 = 199.00), a whole number greater than zero; currency defaults to the shop\'s default. The change waits for approval with the old and the new price; the price in the shop does not change until a person approves it.')]
#[IsDestructive(false)]
#[IsIdempotent]
final class ProposePriceChangeTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->description('Id of the product, from list_products.')->required(),
            'prices' => $schema->array()->items($schema->object(['variant_id' => $schema->integer()->required(), 'price' => $schema->integer()->description('Minor units, at least 1.')->required(), 'currency' => $schema->string()->description('Currency code, e.g. CZK.')]))->description('One entry per variant.')->required(),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentWrite;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeEdit($user);

        if (($refused = $this->unknownArguments($request, ['product_id', 'prices'])) instanceof Response) {
            return $refused;
        }

        $a = $request->validate([
            'product_id' => ['required', 'integer'],
            'prices' => ['required', 'array', 'min:1', 'max:100'],
            'prices.*.variant_id' => ['required', 'integer'],
            'prices.*.price' => ['required', 'integer', 'min:1'],
            'prices.*.currency' => ['sometimes', 'string', 'size:3'],
        ]);
        $prices = [];

        foreach ((array) $a['prices'] as $row) {
            $row = (array) $row;
            $prices[] = ['variant_id' => (int) $row['variant_id'], 'price' => (int) $row['price'], ...(is_string($row['currency'] ?? null) ? ['currency' => $row['currency']] : [])];
        }

        try {
            $result = CommandBus::dispatch(new ProposeProductChangeCommand(authorId: (int) $user->getKey(), productId: (int) $a['product_id'], prices: $prices));
        } catch (InvalidProductChange $invalid) {
            return $this->refused($invalid->problems, 'The change was not saved');
        }

        return Response::structured([...$result, 'note' => $result['changed']
            ? 'Saved as a change waiting for approval in the admin; the shop is unchanged until a person approves it.'
            : 'Nothing differs from what the shop has, so nothing is waiting.']);
    }
}
