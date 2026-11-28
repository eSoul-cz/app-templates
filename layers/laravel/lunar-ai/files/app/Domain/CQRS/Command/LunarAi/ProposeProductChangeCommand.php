<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use Esoul\Cqrs\Contracts\CommandInterface;

/**
 * Stores a proposed change of a product (texts, SEO, collections, prices, stock) with the old and the new values. It merges into the product's pending change, and never touches the product, its variants or prices.
 *
 * @implements CommandInterface<array{pending_change_id: int|null, changed: bool, lines: list<string>}>
 */
final readonly class ProposeProductChangeCommand implements CommandInterface
{
    public function __construct(
        public int $authorId,
        public int $productId,
        /** @var array<string, string> name, description, meta_title, meta_description */
        public array $texts = [],
        /** @var list<int>|null */
        public ?array $collectionIds = null,
        /** @var list<array{variant_id: int, price: int, currency?: string}> */
        public array $prices = [],
        /** @var list<array{variant_id: int, stock: int}> */
        public array $stock = [],
    ) {}
}
