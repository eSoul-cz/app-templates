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
     * @param array<string, string>       $layerConditions layer => the addon its `layer.json` names in `whenAddon`; a layer that is not a key always applies
     * @param array<string, array<string, string>> $layerRoots layer => variant => the directory its `files/` land in (`into` of its `layer.json`); a layer that is not a key lands at the project root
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
        public array $layerConditions = [],
        public array $layerRoots = [],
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

    /**
     * The layers of the variant that apply to a project that has the addons `$present` (names, the addon itself included): the unconditional ones
     * and those whose `whenAddon` is among them, in the variant's order.
     *
     * @param list<string> $present
     *
     * @return list<string>
     */
    public function appliedLayers(string $variant, array $present): array {
        return array_values(array_filter(
            $this->layersFor($variant),
            fn (string $layer): bool => ! isset($this->layerConditions[$layer]) || in_array($this->layerConditions[$layer], $present, true),
        ));
    }

    /**
     * The layers of the variant that {@see appliedLayers()} leaves out, each with the addon it needs.
     *
     * @param list<string> $present
     *
     * @return array<string, string> layer => addon name
     */
    public function skippedLayers(string $variant, array $present): array {
        $skipped = [];
        foreach ($this->layersFor($variant) as $layer) {
            $needs = $this->layerConditions[$layer] ?? null;
            if ($needs !== null && ! in_array($needs, $present, true)) {
                $skipped[$layer] = $needs;
            }
        }

        return $skipped;
    }

    /**
     * Two layers that insert into the same slot of the same file would produce two blocks of the same addon, and the second would only be
     * skipped as "block exists". One slot gets one insert file per addon: the layers are to be merged into one.
     *
     * @param list<string> $layers          layers of the variant, in order
     * @param bool         $separateConditions layers that wait for different addons are not compared: they may exclude each other, and
     *                                      {@see ensureOneInsertPerSlot()} is called again with the layers that really apply to a project
     */
    public function ensureOneInsertPerSlot(string $variant, array $layers, bool $separateConditions): void {
        $seen = [];
        foreach ($layers as $layer) {
            foreach (array_keys(LayerFiles::list($this->layerPath($layer) . '/insert')) as $key) {
                foreach ($seen[$key] ?? [] as $earlier) {
                    $first = $this->layerConditions[$earlier] ?? null;
                    $second = $this->layerConditions[$layer] ?? null;
                    if ($separateConditions && $first !== null && $second !== null && $first !== $second) {
                        continue;
                    }

                    throw new TemplateException(sprintf(
                        'Addon "%s", variant "%s": layers "%s" and "%s" both have insert/%s. An addon inserts one block per slot and file; put the text in one layer.',
                        $this->name,
                        $variant,
                        $earlier,
                        $layer,
                        $key,
                    ));
                }
                $seen[$key][] = $layer;
            }
        }
    }

    /**
     * The directory (relative to the project, no trailing slash) the `files/` of the layer land in for the variant: `into` of its `layer.json`,
     * or '' (the project root) for a layer that has none.
     */
    public function filesInto(string $layer, string $variant): string {
        return $this->layerRoots[$layer][$variant] ?? '';
    }

    public function layerPath(string $layer): string {
        return $this->layerRoot . '/' . $layer;
    }
}
