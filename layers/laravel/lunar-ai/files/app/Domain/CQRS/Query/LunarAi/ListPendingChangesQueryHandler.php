<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use App\Domain\CQRS\LunarAi\ProductTexts;
use App\Infrastructure\Models\AiPendingChange;
use Esoul\Cqrs\Attributes\HandlesQuery;
use Esoul\Cqrs\Contracts\QueryHandlerInterface;
use Esoul\Cqrs\Contracts\QueryInterface;
use LogicException;

#[HandlesQuery(ListPendingChangesQuery::class)]
final readonly class ListPendingChangesQueryHandler implements QueryHandlerInterface
{
    /** @return list<array<string, mixed>> */
    public function handle(QueryInterface $query): array
    {
        if ( ! $query instanceof ListPendingChangesQuery) {
            throw new LogicException('Unsupported query: ' . $query::class);
        }

        return AiPendingChange::query()->with(['product', 'author'])->where('status', $query->status)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(max(1, min(100, $query->limit)))->get()
            ->map(static fn (AiPendingChange $change): array => [
                'id' => $change->id,
                'product_id' => $change->product_id,
                'product' => $change->product === null ? null : ProductTexts::read($change->product, 'name'),
                'status' => $change->status->value,
                'author' => (string) $change->author?->getAttribute('name'),
                'created_at' => $change->created_at->toIso8601String(),
                'changes' => $change->lines(),
            ])->values()->all();
    }
}
