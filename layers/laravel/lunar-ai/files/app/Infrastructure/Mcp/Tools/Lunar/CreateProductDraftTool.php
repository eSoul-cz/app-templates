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
use App\Domain\CQRS\Command\LunarAi\CreateProductDraftCommand;

#[Name('create_product_draft')]
#[Title('Create a product draft')]
#[Description('Creates a NEW product with one variant in the status draft: it is not in the shop until a person publishes it in the admin. Price in minor units (e.g. 19900 for 199.00) in the default currency, greater than zero; plain text only (HTML is removed). It cannot publish.')]
#[IsDestructive(false)]
final class CreateProductDraftTool extends CatalogueTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Product name, at most 255 characters.')->required(),
            'sku' => $schema->string()->description('Unique SKU of the variant.')->required(),
            'price' => $schema->integer()->description('Price in minor units of the default currency, at least 1.')->required(),
            'stock' => $schema->integer()->description('Stock, 0 or more; default 0.'),
            'description' => $schema->string()->description('Description, plain text.'),
            'meta_title' => $schema->string()->description('SEO title, at most 255 characters.'),
            'meta_description' => $schema->string()->description('SEO description, at most 500 characters.'),
            'collection_ids' => $schema->array()->items($schema->integer())->description('Ids from list_collections.'),
        ];
    }

    protected function requiredScope(): ConnectorScope
    {
        return ConnectorScope::ContentWrite;
    }

    protected function execute(Request $request, Staff $user): Response|ResponseFactory
    {
        $this->authorizeEdit($user);

        if (($refused = $this->unknownArguments($request, ['name', 'sku', 'price', 'stock', 'description', 'meta_title', 'meta_description', 'collection_ids'])) instanceof Response) {
            return $refused;
        }

        $a = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'price' => ['required', 'integer', 'min:1'],
            'stock' => ['sometimes', 'integer', 'min:0'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'collection_ids' => ['sometimes', 'array', 'max:50'],
            'collection_ids.*' => ['integer'],
        ]);

        try {
            $created = CommandBus::dispatch(new CreateProductDraftCommand(
                authorId: (int) $user->getKey(),
                name: (string) $a['name'],
                sku: (string) $a['sku'],
                price: (int) $a['price'],
                stock: (int) ($a['stock'] ?? 0),
                description: is_string($a['description'] ?? null) ? $a['description'] : null,
                metaTitle: is_string($a['meta_title'] ?? null) ? $a['meta_title'] : null,
                metaDescription: is_string($a['meta_description'] ?? null) ? $a['meta_description'] : null,
                collectionIds: array_map(intval(...), is_array($a['collection_ids'] ?? null) ? $a['collection_ids'] : []),
            ));
        } catch (InvalidProductChange $invalid) {
            return $this->refused($invalid->problems, 'The product was not created');
        }

        return Response::structured([...$created, 'status' => 'draft', 'note' => 'Created as a draft: not in the shop. A person publishes it in the admin.']);
    }
}
