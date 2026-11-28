<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use Esoul\Cqrs\Attributes\HandlesQuery;
use Esoul\Cqrs\Contracts\QueryHandlerInterface;
use Esoul\Cqrs\Contracts\QueryInterface;
use LogicException;
use Lunar\Models\Collection;

#[HandlesQuery(ListCollectionsQuery::class)]
final readonly class ListCollectionsQueryHandler implements QueryHandlerInterface
{
    /** @return list<array<string, mixed>> */
    public function handle(QueryInterface $query): array
    {
        if ( ! $query instanceof ListCollectionsQuery) {
            throw new LogicException('Unsupported query: ' . $query::class);
        }

        return Collection::query()->orderBy('id')->limit(500)->get()
            ->map(static fn (Collection $collection): array => ['id' => (int) $collection->getKey(), 'name' => ProductTexts::read($collection, 'name')])
            ->values()->all();
    }
}
