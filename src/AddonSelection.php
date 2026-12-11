<?php

declare(strict_types=1);

namespace ESoul\AppTemplates;

/**
 * The addons a build of one variant applies: the ones the variant always carries (`addons` of `variants/<name>.json`), its default addons
 * (`defaultAddons`, addons of this repository) and the ones asked for with `--addon`, with these rules:
 *
 * - a carried addon is always applied (also with `--no-default-addons`), and asking for it again is an error;
 * - an asked-for addon, or a default one, that conflicts with a carried addon is an error: the carried one cannot be replaced;
 * - an addon that is both default and asked for is applied once;
 * - an asked-for addon that conflicts with a default one **replaces** it (the explicit choice wins), so `--addon=tailwind-shadcn` builds a variant
 *   without its default `design-system`;
 * - two asked-for addons that conflict are an error, and so are two default ones;
 * - no defaults at all with `$defaults = false` (`--no-default-addons`: the neutral base).
 *
 * The carried addons come first, then the defaults in the order the variant lists them, then the asked-for ones in the order given.
 * Every addon must declare the variant.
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
        $loader = new AddonLoader($this->catalog);

        $carried = [];
        foreach ($variant->addons as $name) {
            $addon = $loader->inRepository($name);
            $addon->layersFor($variant->name);
            $carried[$name] = $addon;
        }

        $asked = [];
        foreach ($explicit as $addon) {
            if (array_key_exists($addon->name, $carried)) {
                throw new TemplateException(sprintf(
                    'Variant "%s" always carries the addon "%s" (the "addons" key of variants/%s.json), so it is not applied again.',
                    $variant->name,
                    $addon->name,
                    $variant->name,
                ));
            }
            $addon->layersFor($variant->name);
            $asked[$addon->name] = $addon;
        }
        $asked = array_values($asked);
        self::assertNoConflict($asked, 'asked for');
        self::assertNoConflictWithCarried($variant, $asked, $carried, 'asked for');

        $selected = [];
        if ($defaults && $variant->defaultAddons !== []) {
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
            self::assertNoConflictWithCarried($variant, $standard, $carried, 'default');

            $askedNames = array_fill_keys(array_map(static fn (Addon $addon): string => $addon->name, $asked), true);
            foreach ($standard as $addon) {
                if (isset($askedNames[$addon->name]) || self::conflictsWithAny($addon, $asked)) {
                    continue;
                }
                $selected[] = $addon;
            }
        }

        return [...array_values($carried), ...$selected, ...$asked];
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

    /**
     * @param list<Addon>          $addons  asked for or default addons
     * @param array<string, Addon> $carried the addons the variant always carries
     */
    private static function assertNoConflictWithCarried(Variant $variant, array $addons, array $carried, string $kind): void {
        foreach ($addons as $addon) {
            foreach ($carried as $other) {
                if ($addon->conflictsWith($other)) {
                    throw new TemplateException(sprintf(
                        'The %s addon "%s" conflicts with "%s", which variant "%s" always carries (the "addons" key of variants/%s.json): a carried addon is not replaced.',
                        $kind,
                        $addon->name,
                        $other->name,
                        $variant->name,
                        $variant->name,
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
}
