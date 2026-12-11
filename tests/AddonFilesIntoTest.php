<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\AddonLoader;
use ESoul\AppTemplates\Builder;
use ESoul\AppTemplates\Catalog;
use ESoul\AppTemplates\TemplateException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;

/**
 * `into` in the `layer.json` of an addon layer: the `files/` of the layer land below the directory the variant maps to, so the same sources are written
 * once and placed under a different root in each variant. The fixture is an addon `ui` with a layer `components` for the variants `web` (`src/ui`) and
 * `app` (`resources/js/ui`), and a layer `core` without `into`.
 */
final class AddonFilesIntoTest extends AddonTestCase
{
    private function fixtures(string $layerJson = '{"into": {"web": "src/ui", "app": "resources/js/ui/"}}'): void {
        $this->variant([['layer' => 'base']], 'web');
        $this->variant([['layer' => 'base']], 'app');
        $this->put('layers/addons/ui/core/files/ui.txt', "ui\n");
        $this->put('layers/addons/ui/components/layer.json', $layerJson);
        $this->put('layers/addons/ui/components/files/Button/Button.vue', "button\n");
        $this->put('layers/addons/ui/components/files/types.ts', "types\n");
        $this->manifest('ui', [
            'web' => ['addons/ui/core', 'addons/ui/components'],
            'app' => ['addons/ui/core', 'addons/ui/components'],
        ]);
    }

    private function buildInto(string $variant): string {
        $loader = new AddonLoader(new Catalog($this->root));

        return new Builder(new Catalog($this->root))->build($variant, $this->root . '/build', self::COMMIT, [$loader->load('ui')], false);
    }

    public function test_the_same_sources_land_under_the_root_of_each_variant(): void {
        $this->fixtures();

        $web = $this->buildInto('web');
        $app = $this->buildInto('app');

        self::assertSame("button\n", $this->read($web, 'src/ui/Button/Button.vue'));
        self::assertSame("types\n", $this->read($web, 'src/ui/types.ts'));
        self::assertSame("button\n", $this->read($app, 'resources/js/ui/Button/Button.vue'));
        self::assertSame("types\n", $this->read($app, 'resources/js/ui/types.ts'));
        self::assertFileDoesNotExist($web . '/Button/Button.vue');
        self::assertFileDoesNotExist($app . '/src/ui/types.ts');
    }

    public function test_a_layer_without_into_lands_at_the_project_root(): void {
        $this->fixtures();

        self::assertSame("ui\n", $this->read($this->buildInto('web'), 'ui.txt'));
    }

    public function test_apply_places_the_files_like_a_build_and_a_second_apply_changes_nothing(): void {
        $this->fixtures();
        $built = $this->buildInto('app');
        $project = $this->project(variant: 'app');

        $tester = $this->applyTo('ui', $project);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        $first = $this->snapshot($project);
        $second = $this->applyTo('ui', $project);

        self::assertSame(Command::SUCCESS, $second->getStatusCode(), $second->getDisplay());
        self::assertSame($first, $this->snapshot($project));
        self::assertSame($this->read($built, 'resources/js/ui/Button/Button.vue'), $this->read($project, 'resources/js/ui/Button/Button.vue'));
        self::assertFileExists($project . '/resources/js/ui/types.ts');
    }

    public function test_an_existing_file_at_the_mapped_path_is_kept_by_apply_and_refused_by_a_build(): void {
        $this->fixtures();
        $project = $this->project(['src/ui/types.ts' => "mine\n"], 'web');

        $tester = $this->applyTo('ui', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame("mine\n", $this->read($project, 'src/ui/types.ts'));
        self::assertStringContainsString('src/ui/types.ts', $this->display($tester));

        $this->put('layers/base/files/src/ui/types.ts', "base\n");
        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('files/types.ts lands in src/ui/types.ts, which already exists in the build');
        $this->buildInto('web');
    }

    /** @param non-empty-string $layerJson */
    #[DataProvider('invalidInto')]
    public function test_an_invalid_into_is_refused_when_the_addon_is_loaded(string $layerJson, string $message): void {
        $this->fixtures($layerJson);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining($message);
        new AddonLoader(new Catalog($this->root))->load('ui');
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidInto(): iterable {
        yield 'not an object' => ['{"into": "src/ui"}', '"into" must be a non-empty object'];
        yield 'empty' => ['{"into": {}}', '"into" must be a non-empty object'];
        yield 'a variant of the layer is missing' => ['{"into": {"web": "src/ui"}}', '"into" has no directory for variant "app"'];
        yield 'a variant that does not list the layer' => ['{"into": {"web": "a", "app": "b", "other": "c"}}', 'names variant "other", which does not list layer'];
        yield 'not a string' => ['{"into": {"web": 3, "app": "b"}}', '"into.web" must be a relative directory'];
        yield 'outside the project' => ['{"into": {"web": "../x", "app": "b"}}', '"into.web" must be a relative directory'];
        yield 'absolute' => ['{"into": {"web": "/x", "app": "b"}}', '"into.web" must be a relative directory'];
        yield 'the project root' => ['{"into": {"web": "", "app": "b"}}', '"into.web" must be a relative directory'];
    }
}
