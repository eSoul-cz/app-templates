<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Domain\LunarAi\PendingChangeStatus;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\Cqrs\Attributes\HandlesQuery;
use Esoul\Cqrs\Contracts\QueryHandlerInterface;
use Esoul\Cqrs\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use Lunar\Models\Product;

#[HandlesQuery(ListProductsQuery::class)]
final readonly class ListProductsQueryHandler implements QueryHandlerInterface
{
    /** @return array{items: list<array<string, mixed>>, page: int, per_page: int, total: int} */
    public function handle(QueryInterface $query): array
    {
        if ( ! $query instanceof ListProductsQuery) {
            throw new LogicException('Unsupported query: ' . $query::class);
        }

        $perPage = max(1, min(50, $query->perPage));
        $page = max(1, $query->page);
        $search = trim((string) $query->search);
        $builder = Product::query()
            ->when($search !== '', static function (Builder $products) use ($search): void {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $products->where(static fn (Builder $any) => $any->where('attribute_data', 'like', $like)->orWhereHas('variants', static fn (Builder $variants) => $variants->where('sku', 'like', $like)));
            });
        $total = (clone $builder)->count();
        // `id` is the unique tiebreaker of a stable page order.
        $products = $builder->withCount('variants')->orderBy('id')->forPage($page, $perPage)->get();
        $pending = AiPendingChange::query()->whereIn('product_id', $products->modelKeys())->where('status', PendingChangeStatus::Pending)->pluck('product_id')->all();

        return [
            'items' => $products->map(static fn (Product $product): array => [
                'id' => (int) $product->getKey(),
                'name' => ProductTexts::read($product, 'name'),
                'status' => $product->status,
                'variants' => (int) $product->getAttribute('variants_count'),
                'has_pending_change' => in_array($product->getKey(), $pending, true),
            ])->values()->all(),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
        ];
    }
}
