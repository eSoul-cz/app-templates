<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

final readonly class Variant
{
    /**
     * @param list<LayerEntry>   $layers
     * @param VariantChecks|null $checks the checks of the variant's own CI; null: the variant is neither checked nor published
     */
    public function __construct(
        public string $name,
        public string $package,
        public string $description,
        public array $layers,
        public ?VariantChecks $checks = null,
    ) {
    }
}
