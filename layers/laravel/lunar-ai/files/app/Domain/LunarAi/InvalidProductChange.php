<?php

declare(strict_types=1);

namespace App\Domain\LunarAi;

use RuntimeException;

/** An input the catalogue refuses; nothing was saved. */
final class InvalidProductChange extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', $problems));
    }
}
