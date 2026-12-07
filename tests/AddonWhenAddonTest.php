<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\AddonLoader;
use ESoul\AppTemplates\Builder;
use ESoul\AppTemplates\Catalog;
use ESoul\AppTemplates\Command\BuildCommand;
use ESoul\AppTemplates\TemplateException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `whenAddon` in the `layer.json` of an addon layer: the layer is applied only to a project that has that addon. The fixture is an addon `connector`
 * with a layer for each of two conflicting styling addons (`kit`, the default of the variant, and `utility`) and a layer that always applies.
 */
final class AddonWhenAddonTest extends AddonTestCase
{
    private function fixtures(): void {
        $this->variant([['layer' => 'base']], extra: ['defaultAddons' => ['kit']]);
        $this->put('layers/base/merge/esoul-guidelines.json', '{"layers": ["general"]}');
        $this->put('layers/base/files/menu.txt', "start\n# @esoul-slot menu\nend\n");
        foreach (['kit', 'utility'] as $name) {
            $this->put('layers/addons/' . $name . '/core/files/' . $name . '.txt', $name . "\n");
        }
        $this->manifest('kit', ['demo' => ['addons/kit/core']], ['conflicts' => ['utility']]);
        $this->manifest('utility', ['demo' => ['addons/utility/core']]);
        $this->connector($this->root . '/layers', 'addons/connector');
        $this->manifest('connector', ['demo' => ['addons/connector/core', 'addons/connector/kit', 'addons/connector/utility']]);
    }

    /** The layers of `connector` below `$layers/$prefix`: `core` (unconditional), `kit` and `utility` (each inserts into the same slot of the same file). */
    private function connector(string $layers, string $prefix): void {
        $base = rtrim($layers . '/' . $prefix, '/');
        $this->putAbsolute($base . '/core/files/connector.txt', "connector\n");
        foreach (['kit', 'utility'] as $name) {
            $this->putAbsolute($base . '/' . $name . '/layer.json', json_encode(['description' => 'For ' . $name . '.', 'whenAddon' => $name], JSON_THROW_ON_ERROR));
            $this->putAbsolute($base . '/' . $name . '/insert/menu/menu.txt', 'item for ' . $name . "\n");
            $this->putAbsolute($base . '/' . $name . '/files/' . $name . '-connector.txt', $name . " connector\n");
        }
    }

    private function putAbsolute(string $path, string $content): void {
        $this->put(substr($path, strlen($this->root) + 1), $content);
    }

    /**
     * @param list<string> $addons
     *
     * @return string the built directory
     */
    private function buildWith(array $addons, bool $defaults = true): string {
        $loader = new AddonLoader(new Catalog($this->root));

        return new Builder(new Catalog($this->root))->build('demo', $this->root . '/build', self::COMMIT, array_map($loader->load(...), $addons), $defaults);
    }

    /** @return list<string> names recorded in `.esoul/template.json` */
    private function recorded(string $dir): array {
        $addons = $this->json($dir, '.esoul/template.json')['addons'] ?? [];
        self::assertIsArray($addons);

        return array_values(array_map(static fn (mixed $entry): string => is_array($entry) && is_string($entry['name'] ?? null) ? $entry['name'] : '', $addons));
    }

    /** @param list<string> $recorded */
    private function projectWith(array $recorded): string {
        $project = $this->project(['menu.txt' => "start\n# @esoul-slot menu\nend\n"]);
        $this->put('project/.esoul/template.json', (string) json_encode([
            'variant' => 'demo',
            'commit' => self::COMMIT,
            'declined' => [],
            'addons' => array_map(static fn (string $name): array => ['name' => $name], $recorded),
        ]));

        return $project;
    }

    public function test_a_build_applies_the_layer_of_the_default_styling_addon_and_leaves_out_the_other(): void {
        $this->fixtures();

        $built = $this->buildWith(['connector']);

        self::assertSame("start\n# @esoul-addon connector\nitem for kit\n# @esoul-addon-end connector\n# @esoul-slot menu\nend\n", $this->read($built, 'menu.txt'));
        self::assertFileExists($built . '/kit-connector.txt');
        self::assertFileDoesNotExist($built . '/utility-connector.txt');
        self::assertFileExists($built . '/connector.txt');
    }

    public function test_an_asked_for_styling_addon_that_replaces_the_default_selects_its_layer(): void {
        $this->fixtures();

        $built = $this->buildWith(['utility', 'connector']);

        self::assertStringContainsString('item for utility', $this->read($built, 'menu.txt'));
        self::assertStringNotContainsString('item for kit', $this->read($built, 'menu.txt'));
        self::assertFileExists($built . '/utility-connector.txt');
        self::assertFileDoesNotExist($built . '/kit-connector.txt');
    }

    public function test_the_order_of_the_addons_does_not_matter_the_styling_addon_may_come_after(): void {
        $this->fixtures();

        $built = $this->buildWith(['connector', 'utility']);

        self::assertFileExists($built . '/utility-connector.txt');
        self::assertFileDoesNotExist($built . '/kit-connector.txt');
    }

    public function test_without_the_default_addons_only_the_unconditional_layers_apply(): void {
        $this->fixtures();

        $built = $this->buildWith(['connector'], defaults: false);

        self::assertFileExists($built . '/connector.txt');
        self::assertFileDoesNotExist($built . '/kit-connector.txt');
        self::assertFileDoesNotExist($built . '/utility-connector.txt');
        self::assertSame("start\n# @esoul-slot menu\nend\n", $this->read($built, 'menu.txt'));
        self::assertSame(['connector'], $this->recorded($built));
    }

    public function test_the_build_command_names_the_skipped_layers(): void {
        $this->fixtures();
        $this->put('fake-guidelines', "<?php\n");

        $tester = new CommandTester(new BuildCommand($this->root, $this->runner));
        $tester->execute(['variant' => 'demo', '--out' => $this->root . '/cli', '--commit' => self::COMMIT, '--guidelines-bin' => 'fake-guidelines', '--addon' => ['connector']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('skipped layer addons/connector/utility of connector: needs the addon "utility", which the build does not have', $this->display($tester));
        self::assertStringNotContainsString('skipped layer addons/connector/kit', $this->display($tester));
    }

    public function test_apply_takes_the_layer_of_the_styling_addon_the_project_recorded_and_lists_the_other_as_skipped(): void {
        $this->fixtures();
        $project = $this->projectWith(['utility']);

        $tester = $this->applyTo('connector', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame("start\n# @esoul-addon connector\nitem for utility\n# @esoul-addon-end connector\n# @esoul-slot menu\nend\n", $this->read($project, 'menu.txt'));
        self::assertFileExists($project . '/connector.txt');
        self::assertFileDoesNotExist($project . '/kit-connector.txt');
        self::assertStringContainsString('Skipped layer addons/connector/kit (needs the addon "kit", which the project does not have)', $this->display($tester));
    }

    public function test_apply_to_a_project_without_the_addon_skips_the_layer_and_still_applies_the_rest(): void {
        $this->fixtures();
        $project = $this->projectWith([]);

        $tester = $this->applyTo('connector', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($project . '/connector.txt');
        self::assertFileDoesNotExist($project . '/kit-connector.txt');
        self::assertFileDoesNotExist($project . '/utility-connector.txt');
        self::assertSame("start\n# @esoul-slot menu\nend\n", $this->read($project, 'menu.txt'));
        self::assertSame(['connector'], $this->recorded($project));
    }

    public function test_a_second_apply_changes_nothing(): void {
        $this->fixtures();
        $project = $this->projectWith(['kit']);
        $this->applyTo('connector', $project);
        $first = $this->snapshot($project);

        $tester = $this->applyTo('connector', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame($first, $this->snapshot($project));
    }

    public function test_a_layer_may_wait_for_the_addon_that_is_being_applied(): void {
        $this->fixtures();
        $this->put('layers/addons/kit/core/layer.json', '{"whenAddon": "kit"}');
        $project = $this->projectWith([]);

        $tester = $this->applyTo('kit', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($project . '/kit.txt');
    }

    public function test_a_build_and_an_apply_of_an_external_addon_by_path_select_the_same_layers(): void {
        $this->fixtures();
        $external = $this->root . '/external';
        $this->putAbsolute($external . '/addon.json', (string) json_encode([
            'name' => 'ext',
            'description' => 'External.',
            'variants' => ['demo' => ['core', 'kit', 'utility']],
        ]));
        $this->connector($external . '/layers', '');
        $this->put('external/layers/core/files/ext.txt', "ext\n");

        $built = $this->buildWith([$external]);
        $project = $this->projectWith(['kit']);
        $tester = $this->applyTo($external, $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($built . '/kit-connector.txt');
        self::assertFileDoesNotExist($built . '/utility-connector.txt');
        self::assertFileExists($project . '/kit-connector.txt');
        self::assertFileDoesNotExist($project . '/utility-connector.txt');
        self::assertSame($this->read($built, 'menu.txt'), $this->read($project, 'menu.txt'));
    }

    public function test_two_layers_that_apply_together_cannot_insert_into_the_same_slot_and_file(): void {
        $this->fixtures();
        $this->manifest('pulse', ['demo' => ['addons/pulse/core']]);
        $this->put('layers/addons/pulse/core/files/pulse.txt', "pulse\n");
        $this->put('layers/addons/connector/utility/layer.json', '{"whenAddon": "pulse"}');
        $project = $this->projectWith(['kit', 'pulse']);

        $tester = $this->applyTo('connector', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('layers "addons/connector/kit" and "addons/connector/utility" both have insert/menu/menu.txt', $this->display($tester));
        self::assertFileDoesNotExist($project . '/connector.txt');
    }

    public function test_layers_with_different_conditions_may_insert_into_the_same_slot_and_file(): void {
        $this->fixtures();

        new AddonLoader(new Catalog($this->root))->load('connector');

        $this->expectNotToPerformAssertions();
    }

    public function test_a_conditional_layer_and_an_unconditional_one_cannot_insert_into_the_same_slot_and_file(): void {
        $this->fixtures();
        $this->put('layers/addons/connector/core/insert/menu/menu.txt', "always\n");

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('layers "addons/connector/core" and "addons/connector/kit" both have insert/menu/menu.txt');
        new AddonLoader(new Catalog($this->root))->load('connector');
    }

    public function test_two_layers_with_the_same_condition_cannot_insert_into_the_same_slot_and_file(): void {
        $this->fixtures();
        $this->put('layers/addons/connector/utility/layer.json', '{"whenAddon": "kit"}');

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('both have insert/menu/menu.txt');
        new AddonLoader(new Catalog($this->root))->load('connector');
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidConditions(): iterable {
        yield 'not a string' => ['{"whenAddon": 3}', '"whenAddon" must be an addon name'];
        yield 'not an addon name' => ['{"whenAddon": "Design System"}', '"whenAddon" must be an addon name'];
        yield 'empty' => ['{"whenAddon": ""}', '"whenAddon" must be an addon name'];
        yield 'not an object' => ['["kit"]', 'must contain a JSON object'];
    }

    #[DataProvider('invalidConditions')]
    public function test_an_invalid_layer_json_is_an_error_when_the_addon_is_loaded(string $layerJson, string $message): void {
        $this->fixtures();
        $this->put('layers/addons/connector/kit/layer.json', $layerJson);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining($message);
        new AddonLoader(new Catalog($this->root))->load('connector');
    }

    public function test_a_layer_json_without_when_addon_is_an_unconditional_layer(): void {
        $this->fixtures();
        $this->put('layers/addons/connector/kit/layer.json', '{"description": "Only a description."}');
        $this->put('layers/addons/connector/kit/insert/menu/menu.txt', "kit\n");
        $this->put('layers/addons/connector/utility/insert/menu/menu.txt', "utility\n");
        $this->put('layers/addons/connector/utility/layer.json', '{"description": "Only a description."}');

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('both have insert/menu/menu.txt');
        new AddonLoader(new Catalog($this->root))->load('connector');
    }
}
