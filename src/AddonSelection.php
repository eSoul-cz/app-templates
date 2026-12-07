<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

/**
 * The addons a build of one variant applies: the variant's default addons (`defaultAddons` of `variants/<name>.json`, addons of this repository)
 * and the ones asked for with `--addon`, with these rules:
 *
 * - an addon that is both default and asked for is applied once;
 * - an asked-for addon that conflicts with a default one **replaces** it (the explicit choice wins), so `--addon=tailwind-shadcn` builds a variant
 *   without its default `design-system`;
 * - two asked-for addons that conflict are an error, and so are two default ones;
 * - no defaults at all with `$defaults = false` (`--no-default-addons`: the neutral base).
 *
 * The defaults come first, in the order the variant lists them, then the asked-for ones in the order given.
 */
final readonly class AddonSelection
{
    public function __construct(private Catalog $catalog) {
    }

    /**
     * @param list<Addon> $explicit the addons asked for
     *
     * @return list<Addon>
     */
    public function resolve(Variant $variant, array $explicit, bool $defaults = true): array {
        $asked = [];
        foreach ($explicit as $addon) {
            $addon->layersFor($variant->name);
            $asked[$addon->name] = $addon;
        }
        $asked = array_values($asked);
        self::assertNoConflict($asked, 'asked for');

        $selected = [];
        if ($defaults && $variant->defaultAddons !== []) {
            $loader = new AddonLoader($this->catalog);
            $standard = [];
            foreach ($variant->defaultAddons as $name) {
                $addon = $loader->inRepository($name);
                if ( ! array_key_exists($variant->name, $addon->variants)) {
                    throw new TemplateException(sprintf(
                        'Variant "%s" lists "%s" in defaultAddons, but the addon does not support it. It declares: %s.',
                        $variant->name,
                        $name,
                        implode(', ', array_keys($addon->variants)),
                    ));
                }
                $standard[] = $addon;
            }
            self::assertNoConflict($standard, 'default');

            foreach ($standard as $addon) {
                if (self::conflictsWithAny($addon, $asked) || array_key_exists($addon->name, self::byName($asked))) {
                    continue;
                }
                $selected[] = $addon;
            }
        }

        return [...$selected, ...$asked];
    }

    /** @param list<Addon> $addons */
    private static function assertNoConflict(array $addons, string $kind): void {
        foreach ($addons as $index => $addon) {
            foreach (array_slice($addons, $index + 1) as $other) {
                if ($addon->conflictsWith($other)) {
                    throw new TemplateException(sprintf(
                        'The addons "%s" and "%s" conflict: a project has one of them. %s',
                        $addon->name,
                        $other->name,
                        $kind === 'default'
                            ? 'The variant lists both in defaultAddons.'
                            : 'Ask for one of them (an addon that conflicts with a default one replaces it).',
                    ));
                }
            }
        }
    }

    /** @param list<Addon> $addons */
    private static function conflictsWithAny(Addon $addon, array $addons): bool {
        foreach ($addons as $other) {
            if ($addon->conflictsWith($other)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<Addon> $addons
     *
     * @return array<string, Addon>
     */
    private static function byName(array $addons): array {
        $byName = [];
        foreach ($addons as $addon) {
            $byName[$addon->name] = $addon;
        }

        return $byName;
    }
}
