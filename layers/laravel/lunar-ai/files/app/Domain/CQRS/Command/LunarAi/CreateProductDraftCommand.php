<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use Esoul\Cqrs\Contracts\CommandInterface;

/**
 * Creates a product with one variant in the Lunar status `draft`, which no shop page shows. The only place the assistant writes catalogue data directly.
 *
 * @implements CommandInterface<array{product_id: int, variant_id: int}>
 */
final readonly class CreateProductDraftCommand implements CommandInterface
{
    public function __construct(
        public int $authorId,
        public string $name,
        public string $sku,
        public int $price,
        public int $stock,
        public ?string $description = null,
        public ?string $metaTitle = null,
        public ?string $metaDescription = null,
        /** @var list<int> */
        public array $collectionIds = [],
    ) {}
}
