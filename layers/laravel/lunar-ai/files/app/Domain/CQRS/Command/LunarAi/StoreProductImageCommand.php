<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\LunarAi;

use Esoul\Cqrs\Contracts\CommandInterface;

/**
 * Stores an image: on a draft product directly, on any other product in its pending change (applied by a person).
 *
 * @implements CommandInterface<array{attached_to: string, pending_change_id: int|null, mime: string, width: int, height: int, bytes: int}>
 */
final readonly class StoreProductImageCommand implements CommandInterface
{
    public function __construct(
        public int $authorId,
        public int $productId,
        public string $filename,
        public string $contents,
    ) {}
}
