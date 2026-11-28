<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use Esoul\Cqrs\Contracts\QueryInterface;

/**
 * One product: texts, SEO, collections, variants with SKU, prices and stock, images and its pending change.
 *
 * @implements QueryInterface<array<string, mixed>|null>
 */
final readonly class GetProductQuery implements QueryInterface
{
    public function __construct(public int $productId) {}
}
