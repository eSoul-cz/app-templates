<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Query\LunarAi;

use Esoul\Cqrs\Contracts\QueryInterface;

/**
 * The collections a product can be put in.
 *
 * @implements QueryInterface<list<array<string, mixed>>>
 */
final readonly class ListCollectionsQuery implements QueryInterface
{
}
