<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

final readonly class Variant
{
    /**
     * @param list<LayerEntry>   $layers
     * @param VariantChecks|null $checks        the checks of the variant's own CI; null: the variant is neither checked nor published
     * @param list<string>       $defaultAddons names of the addons of this repository that every build of the variant applies unless asked otherwise
     * @param list<string>       $addons        addons of this repository every build of the variant applies after its layers, whatever else is asked (`addons` key)
     */
    public function __construct(
        public string $name,
        public string $package,
        public string $description,
        public array $layers,
        public ?VariantChecks $checks = null,
        public array $defaultAddons = [],
        public array $addons = [],
    ) {
    }
}
