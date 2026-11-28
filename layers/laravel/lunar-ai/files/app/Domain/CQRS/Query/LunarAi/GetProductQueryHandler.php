<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Domain\LunarAi\PendingChangeStatus;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\Cqrs\Attributes\HandlesQuery;
use Esoul\Cqrs\Contracts\QueryHandlerInterface;
use Esoul\Cqrs\Contracts\QueryInterface;
use LogicException;
use Lunar\Models\Collection;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

#[HandlesQuery(GetProductQuery::class)]
final readonly class GetProductQueryHandler implements QueryHandlerInterface
{
    /** @return array<string, mixed>|null */
    public function handle(QueryInterface $query): ?array
    {
        if ( ! $query instanceof GetProductQuery) {
            throw new LogicException('Unsupported query: ' . $query::class);
        }

        $product = Product::query()->with(['variants.prices.currency', 'collections', 'media'])->find($query->productId);

        if ($product === null) {
            return null;
        }

        $pending = AiPendingChange::query()->with('author')->where('product_id', $product->getKey())->where('status', PendingChangeStatus::Pending)->first();

        return [
            'id' => (int) $product->getKey(),
            'status' => $product->status,
            'name' => ProductTexts::read($product, 'name'),
            'description' => ProductTexts::read($product, 'description'),
            'meta_title' => ProductTexts::read($product, 'meta_title'),
            'meta_description' => ProductTexts::read($product, 'meta_description'),
            'collections' => $product->collections->map(static fn (Collection $collection): array => ['id' => (int) $collection->getKey(), 'name' => ProductTexts::read($collection, 'name')])->values()->all(),
            'variants' => $product->variants->map(static fn (ProductVariant $variant): array => [
                'id' => (int) $variant->getKey(),
                'sku' => $variant->sku,
                'stock' => (int) $variant->stock,
                'prices' => $variant->prices->whereNull('customer_group_id')->where('min_quantity', 1)->map(static fn (Price $price): array => ['currency' => $price->currency->code, 'minor_units' => (int) $price->price->value])->values()->all(),
            ])->values()->all(),
            'images' => $product->images->map(static fn ($image): array => ['name' => (string) $image->getAttribute('file_name'), 'url' => (string) $image->getAttribute('original_url')])->values()->all(),
            'pending_change' => $pending === null ? null : [
                'id' => $pending->id,
                'note' => 'Not in the shop: waiting for a person to approve it in the admin.',
                'author' => (string) $pending->author?->getAttribute('name'),
                'created_at' => $pending->created_at->toIso8601String(),
                'changes' => $pending->lines(),
            ],
        ];
    }
}
