<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use Esoul\Cqrs\Contracts\QueryInterface;

/**
 * A page of products (minimal fields), optionally found by name or SKU.
 *
 * @implements QueryInterface<array{items: list<array<string, mixed>>, page: int, per_page: int, total: int}>
 */
final readonly class ListProductsQuery implements QueryInterface
{
    public function __construct(public ?string $search = null, public int $page = 1, public int $perPage = 20) {}
}
