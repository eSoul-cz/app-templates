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

#[Name('propose_product_change')]
#[Title('Propose a change of a product')]
#[Description('Proposes new name, description, SEO title and description or collections of a product (plain text, HTML is removed); send only what changes. Stored as a change waiting for approval with the old and the new values; the shop does not change until a person approves it.')]
#[IsDestructive(false)]
#[IsIdempotent]
final class ProposeProductChangeTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'product_id' => $schema->integer()->description('Id of the product, from list_products.')->required(),
            'name' => $schema->string()->description('New name.'),
            'description' => $schema->string()->description('New description, plain text.'),
            'meta_title' => $schema->string()->description('New SEO title.'),
            'meta_description' => $schema->string()->description('New SEO description.'),
            'collection_ids' => $schema->array()->items($schema->integer())->description('The complete new list of collection ids.'),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentWrite;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeEdit($user);

        if (($refused = $this->unknownArguments($request, ['product_id', 'name', 'description', 'meta_title', 'meta_description', 'collection_ids'])) instanceof Response) {
            return $refused;
        }

        $a = $request->validate([
            'product_id' => ['required', 'integer'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'collection_ids' => ['sometimes', 'array', 'max:50'],
            'collection_ids.*' => ['integer'],
        ]);
        $texts = [];

        foreach (['name', 'description', 'meta_title', 'meta_description'] as $key) {
            array_key_exists($key, $a) && $texts[$key] = is_string($a[$key]) ? $a[$key] : '';
        }

        if ($texts === [] && ! array_key_exists('collection_ids', $a)) {
            return $this->refused(['Send at least one of name, description, meta_title, meta_description, collection_ids.']);
        }

        try {
            $result = CommandBus::dispatch(new ProposeProductChangeCommand(authorId: (int) $user->getKey(), productId: (int) $a['product_id'], texts: $texts, collectionIds: array_key_exists('collection_ids', $a) ? array_map(intval(...), (array) $a['collection_ids']) : null));
        } catch (InvalidProductChange $invalid) {
            return $this->refused($invalid->problems, 'The change was not saved');
        }

        return Response::structured([...$result, 'note' => $result['changed']
            ? 'Saved as a change waiting for approval in the admin; the shop is unchanged until a person approves it.'
            : 'Nothing differs from what the shop has, so nothing is waiting.']);
    }
}
