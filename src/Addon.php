<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

/** A validated addon (see {@see AddonLoader}): an optional capability a project takes on top of its variant. */
final readonly class Addon
{
    public const string ADDON_PLACEHOLDER = '@addon';

    /**
     * @param array<string, list<string>> $variants  supported variant => the addon's layers, in order
     * @param list<string>                $steps     manual steps printed after applying
     * @param string                      $layerRoot directory that holds the layers (`<repo>/layers` or `<addon>/layers`)
     * @param string|null                 $source    URL or path an external addon was loaded from; null for an addon of this repository
     * @param string|null                 $commit    commit of the external addon's repository when it is a git checkout
     * @param list<string>                $prepareCommands `ci.extraPrepareCommands`: commands the CI runs in a project with the addon
     *                                                     after its prepare commands (the compiles the addon adds to the Jenkinsfile)
     * @param list<string>                $conflicts names of the addons this one cannot share a project with (the relation holds in both directions)
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $variants,
        public array $steps,
        public string $layerRoot,
        public ?string $source = null,
        public ?string $commit = null,
        public array $prepareCommands = [],
        public array $conflicts = [],
    ) {
    }

    public function isExternal(): bool {
        return $this->source !== null;
    }

    /** Whether a project can have only one of the two: either of them names the other in `conflicts`. */
    public function conflictsWith(self $other): bool {
        return $this->name !== $other->name
            && (in_array($other->name, $this->conflicts, true) || in_array($this->name, $other->conflicts, true));
    }

    /** @return list<string> */
    public function layersFor(string $variant): array {
        $layers = $this->variants[$variant] ?? null;
        if ($layers === null) {
            throw new TemplateException(sprintf(
                'Addon "%s" does not support variant "%s". It declares: %s.',
                $this->name,
                $variant,
                implode(', ', array_keys($this->variants)),
            ));
        }

        return $layers;
    }

    public function layerPath(string $layer): string {
        return $this->layerRoot . '/' . $layer;
    }
}
