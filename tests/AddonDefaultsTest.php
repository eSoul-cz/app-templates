<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\AddonLoader;
use ESoul\AppTemplates\Builder;
use ESoul\AppTemplates\Catalog;
use ESoul\AppTemplates\Command\BuildCommand;
use ESoul\AppTemplates\TemplateException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/** Default addons of a variant (`defaultAddons`) and the `conflicts` of addons: the rules of a build and of `addon:apply`. */
final class AddonDefaultsTest extends AddonTestCase
{
    /** Two styling addons that exclude each other (`kit` is the variant's default) and an independent one. */
    private function fixtures(string $conflicts = 'declared by kit'): void {
        $this->variant([['layer' => 'base']], extra: ['defaultAddons' => ['kit']]);
        $this->put('layers/base/merge/esoul-guidelines.json', '{"layers": ["general"]}');
        foreach (['kit', 'utility', 'pulse'] as $name) {
            $this->put('layers/addons/' . $name . '/core/files/' . $name . '.txt', $name . "\n");
            $this->put('layers/addons/' . $name . '/core/merge/package.json', json_encode(['devDependencies' => [$name => '^1']], JSON_THROW_ON_ERROR));
        }
        $this->manifest('kit', ['demo' => ['addons/kit/core']], $conflicts === 'declared by kit' ? ['conflicts' => ['utility']] : []);
        $this->manifest('utility', ['demo' => ['addons/utility/core']], $conflicts === 'declared by utility' ? ['conflicts' => ['kit']] : []);
        $this->manifest('pulse', ['demo' => ['addons/pulse/core']]);
    }

    /**
     * @param list<string> $addons
     *
     * @return string the built directory
     */
    private function buildWith(array $addons = [], bool $defaults = true, ?string $commit = self::COMMIT): string {
        $loader = new AddonLoader(new Catalog($this->root));
        $loaded = array_map($loader->load(...), $addons);

        return new Builder(new Catalog($this->root))->build('demo', $this->root . '/build', $commit, $loaded, $defaults);
    }

    /** @return list<string> names recorded in `.esoul/template.json` */
    private function recorded(string $dir): array {
        $addons = $this->json($dir, '.esoul/template.json')['addons'] ?? [];
        self::assertIsArray($addons);

        return array_values(array_map(static fn (mixed $entry): string => is_array($entry) && is_string($entry['name'] ?? null) ? $entry['name'] : '', $addons));
    }

    public function test_a_build_applies_the_default_addons_and_records_them(): void {
        $this->fixtures();

        $built = $this->buildWith();

        self::assertSame("kit\n", $this->read($built, 'kit.txt'));
        self::assertSame(['kit'], $this->recorded($built));
        self::assertFileDoesNotExist($built . '/utility.txt');
    }

    public function test_no_default_addons_builds_the_base_without_an_addons_record(): void {
        $this->fixtures();

        $built = $this->buildWith(defaults: false);

        self::assertFileDoesNotExist($built . '/kit.txt');
        self::assertSame(['variant', 'commit', 'declined'], array_keys($this->json($built, '.esoul/template.json')));
    }

    public function test_an_asked_for_addon_that_conflicts_with_a_default_replaces_it(): void {
        $this->fixtures();

        $built = $this->buildWith(['utility']);

        self::assertFileDoesNotExist($built . '/kit.txt');
        self::assertSame("utility\n", $this->read($built, 'utility.txt'));
        self::assertSame(['utility'], $this->recorded($built));
        self::assertArrayNotHasKey('kit', (array) $this->jsonAt($built, 'package.json', 'devDependencies'));
    }

    public function test_the_conflict_counts_when_only_the_asked_for_addon_declares_it(): void {
        $this->fixtures('declared by utility');

        $built = $this->buildWith(['utility']);

        self::assertSame(['utility'], $this->recorded($built));
    }

    public function test_an_asked_for_addon_that_does_not_conflict_comes_after_the_defaults(): void {
        $this->fixtures();

        $built = $this->buildWith(['pulse']);

        self::assertSame(['kit', 'pulse'], $this->recorded($built));
        self::assertSame(['kit' => '^1', 'pulse' => '^1'], $this->jsonAt($built, 'package.json', 'devDependencies'));
    }

    public function test_asking_for_the_default_addon_applies_it_once(): void {
        $this->fixtures();

        $built = $this->buildWith(['kit', 'pulse']);

        self::assertSame(['kit', 'pulse'], $this->recorded($built));
    }

    public function test_two_asked_for_addons_that_conflict_are_an_error(): void {
        $this->fixtures();

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('"kit" and "utility" conflict');
        $this->buildWith(['kit', 'utility']);
    }

    public function test_no_default_addons_still_refuses_two_asked_for_addons_that_conflict(): void {
        $this->fixtures('declared by utility');

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('conflict');
        $this->buildWith(['utility', 'kit'], defaults: false);
    }

    public function test_two_default_addons_that_conflict_are_an_error(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], extra: ['defaultAddons' => ['kit', 'utility']]);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('lists both in defaultAddons');
        $this->buildWith();
    }

    public function test_an_asked_for_addon_that_conflicts_with_a_carried_one_is_an_error_and_does_not_replace_it(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], extra: ['addons' => ['kit']]);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('"utility" conflicts with "kit", which variant "demo" always carries');
        $this->buildWith(['utility']);
    }

    public function test_a_default_addon_that_conflicts_with_a_carried_one_is_an_error(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], extra: ['addons' => ['utility'], 'defaultAddons' => ['kit']]);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('default addon "kit" conflicts with "utility", which variant "demo" always carries');
        $this->buildWith();
    }

    public function test_a_variant_that_carries_an_addon_does_not_list_it_as_a_default(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], extra: ['addons' => ['kit'], 'defaultAddons' => ['kit']]);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('"kit" is in "addons" and in "defaultAddons"');
        $this->buildWith();
    }

    public function test_a_carried_addon_is_applied_before_the_defaults_and_also_without_them(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], extra: ['addons' => ['pulse'], 'defaultAddons' => ['kit']]);

        self::assertSame(['pulse', 'kit'], $this->recorded($this->buildWith()));
        self::assertSame(['pulse'], $this->recorded($this->buildWith(defaults: false)));
    }

    public function test_a_default_addon_that_does_not_support_the_variant_is_an_error(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], 'other');
        $this->variant([['layer' => 'base']], extra: ['defaultAddons' => ['kit']]);
        $this->manifest('kit', ['other' => ['addons/kit/core']]);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('lists "kit" in defaultAddons, but the addon does not support it');
        $this->buildWith();
    }

    public function test_an_unknown_default_addon_is_an_error(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], extra: ['defaultAddons' => ['missing']]);

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('Unknown addon "missing"');
        $this->buildWith();
    }

    public function test_default_addons_are_applied_without_a_source_commit_but_asking_for_one_still_needs_it(): void {
        $this->fixtures();

        $built = $this->buildWith(commit: null);

        self::assertSame("kit\n", $this->read($built, 'kit.txt'));
        self::assertFileDoesNotExist($built . '/.esoul/template.json');

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('needs a source commit');
        $this->buildWith(['pulse'], commit: null);
    }

    public function test_a_default_build_equals_the_base_plus_apply_of_the_default_addon(): void {
        $this->fixtures();
        $base = $this->buildWith(defaults: false);
        $this->copyDir($base, $this->root . '/applied');

        $built = $this->buildWith();
        $tester = $this->applyTo('kit', $this->root . '/applied');

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame($this->snapshot($this->root . '/applied'), $this->snapshot($built));
    }

    /** @param array<string, bool|string|list<string>> $options */
    private function runBuild(array $options): CommandTester {
        $this->put('fake-guidelines', "<?php\n");
        $tester = new CommandTester(new BuildCommand($this->root, $this->runner));
        $tester->execute(['variant' => 'demo', '--out' => $this->root . '/cli', '--commit' => self::COMMIT, '--guidelines-bin' => 'fake-guidelines', ...$options]);

        return $tester;
    }

    public function test_the_command_builds_the_defaults_and_names_them(): void {
        $this->fixtures();

        $tester = $this->runBuild([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('with kit', $this->display($tester));
        self::assertFileExists($this->root . '/cli/demo/kit.txt');
    }

    public function test_the_command_option_no_default_addons_builds_the_neutral_base(): void {
        $this->fixtures();

        $tester = $this->runBuild(['--no-default-addons' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringNotContainsString(' with ', $this->display($tester));
        self::assertFileDoesNotExist($this->root . '/cli/demo/kit.txt');
    }

    public function test_the_command_drops_the_default_for_an_asked_for_conflicting_addon(): void {
        $this->fixtures();

        $tester = $this->runBuild(['--addon' => ['utility']]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('with utility', $this->display($tester));
        self::assertFileDoesNotExist($this->root . '/cli/demo/kit.txt');
    }

    public function test_the_command_fails_before_building_when_two_asked_for_addons_conflict(): void {
        $this->fixtures();
        $this->variant([['layer' => 'base']], 'second');

        $this->put('fake-guidelines', "<?php\n");
        $tester = new CommandTester(new BuildCommand($this->root, $this->runner));
        $tester->execute(['--all' => true, '--out' => $this->root . '/cli', '--commit' => self::COMMIT, '--guidelines-bin' => 'fake-guidelines', '--addon' => ['kit', 'utility']]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('conflict', $this->display($tester));
        self::assertDirectoryDoesNotExist($this->root . '/cli');
    }

    public function test_apply_refuses_an_addon_that_conflicts_with_a_recorded_one_and_writes_nothing(): void {
        $this->fixtures();
        $project = $this->project(['kit.txt' => "kit\n"]);
        $this->put('project/.esoul/template.json', (string) json_encode(['variant' => 'demo', 'commit' => self::COMMIT, 'declined' => [], 'addons' => [['name' => 'kit']]]));
        $before = $this->snapshot($project);

        $tester = $this->applyTo('utility', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('"utility" conflicts with "kit"', $this->display($tester));
        self::assertSame($before, $this->snapshot($project));
    }

    public function test_apply_refuses_when_only_the_recorded_addon_declares_the_conflict(): void {
        $this->fixtures('declared by utility');
        $project = $this->project();
        $this->put('project/.esoul/template.json', (string) json_encode(['variant' => 'demo', 'commit' => self::COMMIT, 'declined' => [], 'addons' => [['name' => 'utility']]]));

        $tester = $this->applyTo('kit', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('conflicts with "utility"', $this->display($tester));
        self::assertFileDoesNotExist($project . '/kit.txt');
    }

    public function test_apply_takes_a_conflicting_addon_once_the_recorded_one_is_gone_from_the_record(): void {
        $this->fixtures();
        $project = $this->project();

        $tester = $this->applyTo('utility', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(['utility'], $this->recorded($project));
    }

    public function test_apply_again_of_the_recorded_addon_and_of_an_unrelated_one_is_not_a_conflict(): void {
        $this->fixtures();
        $project = $this->project();
        self::assertSame(Command::SUCCESS, $this->applyTo('kit', $project)->getStatusCode());

        self::assertSame(Command::SUCCESS, $this->applyTo('kit', $project)->getStatusCode());
        self::assertSame(Command::SUCCESS, $this->applyTo('pulse', $project)->getStatusCode());
        self::assertSame(['kit', 'pulse'], $this->recorded($project));
    }

    public function test_a_manifest_cannot_conflict_with_itself_or_name_something_that_is_not_an_addon_name(): void {
        $this->fixtures();
        $this->manifest('pulse', ['demo' => ['addons/pulse/core']], ['conflicts' => ['pulse']]);
        $loader = new AddonLoader(new Catalog($this->root));

        try {
            $loader->inRepository('pulse');
            self::fail('an addon that conflicts with itself must not load');
        } catch (TemplateException $e) {
            self::assertStringContainsString('cannot conflict with itself', $e->getMessage());
        }

        $this->manifest('pulse', ['demo' => ['addons/pulse/core']], ['conflicts' => ['Not A Name']]);
        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('"conflicts" holds addon names');
        $loader->inRepository('pulse');
    }

    public function test_default_addons_must_be_a_list_of_unique_addon_names(): void {
        $this->fixtures();
        $catalog = new Catalog($this->root);

        foreach ([['Kit'], 'kit', ['kit', 'kit']] as $invalid) {
            $this->variant([['layer' => 'base']], extra: ['defaultAddons' => $invalid]);
            try {
                $catalog->variant('demo');
                self::fail('defaultAddons ' . json_encode($invalid) . ' must be refused');
            } catch (TemplateException $e) {
                self::assertStringContainsString('defaultAddons', $e->getMessage());
            }
        }
    }

    public function test_an_addon_can_fill_a_prettierrc(): void {
        $this->fixtures();
        $this->put('layers/base/files/.prettierrc', "{\n    \"semi\": true,\n    \"plugins\": [\"organize\"]\n}\n");
        $this->put('layers/addons/pulse/core/merge/.prettierrc', '{"semi": false, "plugins": ["tailwind"], "tailwindStylesheet": "app.css"}');

        $built = $this->buildWith(['pulse'], defaults: false);

        self::assertSame(['semi' => true, 'plugins' => ['organize', 'tailwind'], 'tailwindStylesheet' => 'app.css'], $this->json($built, '.prettierrc'));
    }
}
