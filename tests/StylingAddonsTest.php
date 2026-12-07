<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\Addon;
use ESoul\AppTemplates\AddonLoader;
use ESoul\AppTemplates\Builder;
use ESoul\AppTemplates\Catalog;
use ESoul\AppTemplates\TemplateException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The two styling addons of the real catalogue: a project has exactly one of them, and the variants that had a styling system default to the kit. */
final class StylingAddonsTest extends TestCase
{
    private const array DEFAULT_VARIANTS = ['laravel-inertia', 'laravel-inertia-filament', 'laravel-lunar', 'lsr-inertia', 'astro-static', 'astro-cms-frontend'];

    private Catalog $catalog;

    private AddonLoader $loader;

    protected function setUp(): void {
        $this->catalog = new Catalog(dirname(__DIR__));
        $this->loader = new AddonLoader($this->catalog);
    }

    /** @return list<string> */
    private function names(Builder $builder, string $variant, Addon ...$asked): array {
        return array_map(static fn (Addon $addon): string => $addon->name, $builder->addonsFor($variant, array_values($asked)));
    }

    /** @return iterable<string, array{string}> */
    public static function defaultVariants(): iterable {
        foreach (self::DEFAULT_VARIANTS as $variant) {
            yield $variant => [$variant];
        }
    }

    #[DataProvider('defaultVariants')]
    public function test_the_variant_defaults_to_the_kit_and_tailwind_replaces_it(string $variant): void {
        $builder = new Builder($this->catalog);

        self::assertSame(['design-system'], $this->names($builder, $variant));
        self::assertSame(['tailwind-shadcn'], $this->names($builder, $variant, $this->loader->inRepository('tailwind-shadcn')));
        self::assertSame([], $builder->addonsFor($variant, [], false));
    }

    #[DataProvider('defaultVariants')]
    public function test_asking_for_both_styling_addons_is_an_error(string $variant): void {
        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageMatches('/"design-system" and "tailwind-shadcn" conflict/');

        new Builder($this->catalog)->addonsFor($variant, [$this->loader->inRepository('design-system'), $this->loader->inRepository('tailwind-shadcn')]);
    }

    public function test_both_addons_declare_the_same_variants_and_the_variants_without_a_styling_choice_have_no_default(): void {
        $kit = $this->loader->inRepository('design-system');
        $tailwind = $this->loader->inRepository('tailwind-shadcn');

        self::assertEqualsCanonicalizing(self::DEFAULT_VARIANTS, array_keys($kit->variants));
        self::assertEqualsCanonicalizing(self::DEFAULT_VARIANTS, array_keys($tailwind->variants));
        self::assertTrue($kit->conflictsWith($tailwind));
        self::assertTrue($tailwind->conflictsWith($kit));

        foreach ($this->catalog->variantNames() as $variant) {
            $defaults = $this->catalog->variant($variant)->defaultAddons;
            self::assertSame(in_array($variant, self::DEFAULT_VARIANTS, true) ? ['design-system'] : [], $defaults, $variant);
        }
    }
}
