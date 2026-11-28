<?php

declare(strict_types=1);

namespace App\Domain\LunarAi;

use RuntimeException;

/** The price or stock in the shop is not what the assistant saw; the change is not applied and stays pending. */
final class StalePendingChange extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', $problems));
    }
}
