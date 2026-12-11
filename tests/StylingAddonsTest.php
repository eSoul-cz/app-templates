<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\Addon;
use ESoul\AppTemplates\AddonLoader;
use ESoul\AppTemplates\Builder;
use ESoul\AppTemplates\Catalog;
use ESoul\AppTemplates\TemplateException;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;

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

    /** @return iterable<string, array{string, string, string}> variant, the CSS root, the root of the Vue components */
    public static function designSystemRoots(): iterable {
        foreach (['laravel-inertia', 'laravel-inertia-filament', 'laravel-lunar'] as $variant) {
            yield $variant => [$variant, 'resources/css', 'resources/js/design-system/ui'];
        }
        yield 'lsr-inertia' => ['lsr-inertia', 'assets/css', 'assets/js/design-system/ui'];
        yield 'astro-static' => ['astro-static', 'src/styles', 'src/components/ui'];
        yield 'astro-cms-frontend' => ['astro-cms-frontend', 'src/styles', 'src/components/ui'];
    }

    #[DataProvider('designSystemRoots')]
    public function test_the_design_system_puts_its_files_in_the_roots_of_the_variant_and_needs_no_registry(string $variant, string $cssRoot, string $components): void {
        $out = sys_get_temp_dir() . '/esoul-ds-' . bin2hex(random_bytes(4));

        try {
            $built = new Builder($this->catalog)->build($variant, $out);

            // The foundation: the marker the guideline layer package/design-system is selected by.
            self::assertFileExists($built . '/' . $cssRoot . '/design-system/layers.css');
            self::assertFileDoesNotExist($built . '/' . $cssRoot . '/design-system/contract.css');
            self::assertFileExists($built . '/' . $components . '/AppDialog/AppDialog.vue');
            self::assertFileExists($built . '/' . $components . '/AppDialog/AppDialog.css');
            self::assertFileExists($built . '/' . $components . '/AppDialog/AppDialog.a11y.spec.ts');
            self::assertFileDoesNotExist($built . '/' . $components . '/AppDialog/index.ts');

            // Astro: a page loads only the CSS of the components it renders (the Vite plugins of src/integrations/designSystem.mjs).
            if (is_file($built . '/astro.config.mjs')) {
                $config = (string) file_get_contents($built . '/astro.config.mjs');
                self::assertStringContainsString("import { designSystem } from './src/integrations/designSystem.mjs';", $config);
                self::assertStringContainsString('designSystem(),', $config);
                self::assertFileExists($built . '/src/integrations/designSystem.mjs');

                // One folder per component: the Astro and the Vue form, their one CSS file and the stories of both forms.
                self::assertFileExists($built . '/' . $components . '/AppButton/AppButton.astro');
                self::assertFileExists($built . '/' . $components . '/AppButton/AppButton.vue');
                self::assertFileExists($built . '/' . $components . '/AppButton/AppButton.css');
                self::assertFileExists($built . '/' . $components . '/AppButton/AppButton.astro.stories.ts');
                self::assertFileExists($built . '/' . $components . '/AppButton/AppButton.vue.stories.ts');
                self::assertDirectoryDoesNotExist($built . '/' . $components . '/vue');
            }

            $package = (string) file_get_contents($built . '/package.json');
            self::assertStringNotContainsString('@esoul-cz/ui', $package);
            self::assertStringContainsString('"reka-ui"', $package);
            self::assertStringContainsString('"test:a11y"', $package);
            self::assertStringNotContainsString('@esoul-cz', (string) file_get_contents($built . '/pnpm-workspace.yaml'));
            self::assertFileExists($built . '/playwright.a11y.config.ts');
            if (is_file($built . '/.npmrc')) {
                self::assertStringNotContainsString('@esoul-cz', (string) file_get_contents($built . '/.npmrc'));
            }
        } finally {
            new Filesystem()->remove($out);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function astroVariants(): iterable {
        yield 'astro-static' => ['astro-static'];
        yield 'astro-cms-frontend' => ['astro-cms-frontend'];
    }

    /**
     * `scripts/verify-dist.mjs` expects no page of a build that has no HTML and whose project has no page source below src/pages (the
     * styling-neutral base); a build with a styling addon has page sources and is verified in full. The neutral build checks of the
     * Jenkinsfile run `pnpm verify` on the first, this pins what the second relies on.
     */
    #[DataProvider('astroVariants')]
    public function test_only_the_styling_addons_bring_the_pages_that_the_build_verification_requires(string $variant): void {
        $builder = new Builder($this->catalog);
        $pageSources = static function (string $project): array {
            $found = [];
            $pages = $project . '/src/pages';
            if (is_dir($pages)) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pages, FilesystemIterator::SKIP_DOTS)) as $file) {
                    if ($file instanceof SplFileInfo && preg_match('/\.(astro|md|mdx|html)$/', $file->getFilename()) === 1) {
                        $found[] = substr($file->getPathname(), strlen($pages) + 1);
                    }
                }
            }
            sort($found);

            return $found;
        };
        $out = sys_get_temp_dir() . '/esoul-pages-' . bin2hex(random_bytes(4));

        try {
            self::assertSame([], $pageSources($builder->build($variant, $out . '/neutral', null, [], false)));

            $designSystem = $pageSources($builder->build($variant, $out . '/design-system'));
            self::assertNotSame([], $designSystem);
            self::assertContains('404.astro', $designSystem);
            self::assertSame($designSystem, $pageSources($builder->build($variant, $out . '/tailwind', 'abc1234', [$this->loader->inRepository('tailwind-shadcn')])));
        } finally {
            new Filesystem()->remove($out);
        }
    }
}
