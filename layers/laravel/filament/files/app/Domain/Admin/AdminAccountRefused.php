<?php

declare(strict_types=1);

namespace App\Domain\Admin;

use DomainException;

/** A change of an administration account was refused by {@see AdminAccountRule}; nothing was changed. */
final class AdminAccountRefused extends DomainException
{
    public function __construct(public readonly AdminAccountRefusal $refusal)
    {
        parent::__construct("Administration account change refused: {$refusal->value}.");
    }
}
