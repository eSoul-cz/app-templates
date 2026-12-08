<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\Catalog;
use ESoul\AppTemplates\Command\VariantsCommand;
use ESoul\AppTemplates\TemplateException;
use ESoul\AppTemplates\VariantChecks;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class VariantsCommandTest extends BuilderTestCase
{
    /** @param array<string, mixed>|null $ci the `ci` key; null leaves it out */
    private function variantWithChecks(string $name, ?array $ci): void {
        $this->put('variants/' . $name . '.json', (string) json_encode([
            'name' => $name,
            'package' => 'esoul/template-' . $name,
            'description' => 'Demo variant.',
            'layers' => [['layer' => 'base']],
            ...($ci === null ? [] : ['ci' => $ci]),
        ], JSON_UNESCAPED_SLASHES));
    }

    /** @param array<string, bool> $options */
    private function runCommand(array $options = []): CommandTester {
        $tester = new CommandTester(new VariantsCommand($this->root));
        $tester->execute($options);

        return $tester;
    }

    /** @return list<array<string, mixed>> */
    private function listing(CommandTester $tester): array {
        $decoded = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertTrue(array_is_list($decoded));

        /** @var list<array<string, mixed>> $decoded */
        return $decoded;
    }

    public function test_json_lists_each_variant_with_its_kind_and_only_the_keys_of_the_kind(): void {
        $this->variantWithChecks('zeta', ['kind' => 'lsr']);
        $this->variantWithChecks('alpha', ['kind' => 'laravel', 'wayfinder' => true, 'js' => 'full']);
        $this->variantWithChecks('beta', ['kind' => 'laravel', 'js' => 'assets']);
        $this->variantWithChecks('gamma', ['kind' => 'astro', 'env' => ['CMS_SOURCE' => 'fixture'], 'extra' => ['pnpm run fixture:check']]);
        $this->variantWithChecks('delta', ['kind' => 'astro']);
        $this->variantWithChecks('omega', ['kind' => 'root']);

        $tester = $this->runCommand(['--json' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(
            [
                ['name' => 'alpha', 'package' => 'esoul/template-alpha', 'kind' => 'laravel', 'wayfinder' => true, 'js' => 'full'],
                ['name' => 'beta', 'package' => 'esoul/template-beta', 'kind' => 'laravel', 'wayfinder' => false, 'js' => 'assets'],
                ['name' => 'delta', 'package' => 'esoul/template-delta', 'kind' => 'astro'],
                ['name' => 'gamma', 'package' => 'esoul/template-gamma', 'kind' => 'astro', 'env' => ['CMS_SOURCE' => 'fixture'], 'extra' => ['pnpm run fixture:check']],
                ['name' => 'omega', 'package' => 'esoul/template-omega', 'kind' => 'root'],
                ['name' => 'zeta', 'package' => 'esoul/template-zeta', 'kind' => 'lsr'],
            ],
            $this->listing($tester),
        );
    }

    public function test_json_gives_a_variant_the_prepare_commands_of_the_addons_it_carries(): void {
        $this->put('variants/carrier.json', (string) json_encode([
            'name' => 'carrier',
            'package' => 'esoul/template-carrier',
            'description' => 'Demo variant.',
            'layers' => [['layer' => 'base']],
            'addons' => ['i18n'],
            'ci' => ['kind' => 'laravel', 'js' => 'assets'],
        ], JSON_UNESCAPED_SLASHES));
        $this->put('layers/addons/i18n/core/files/a.txt', 'a');
        $this->put('addons/i18n.json', (string) json_encode([
            'name' => 'i18n',
            'description' => 'Demo addon.',
            'variants' => ['carrier' => ['addons/i18n/core']],
            'ci' => ['extraPrepareCommands' => ['php artisan texts:cache:compile']],
        ], JSON_UNESCAPED_SLASHES));

        $tester = $this->runCommand(['--json' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(
            [['name' => 'carrier', 'package' => 'esoul/template-carrier', 'kind' => 'laravel', 'wayfinder' => false, 'js' => 'assets', 'extraPrepareCommands' => ['php artisan texts:cache:compile']]],
            $this->listing($tester),
        );
    }

    public function test_the_catalog_refuses_an_addons_key_that_is_not_a_list_of_names(): void {
        $this->put('variants/demo.json', (string) json_encode(['name' => 'demo', 'package' => 'esoul/template-demo', 'description' => 'x', 'layers' => [['layer' => 'base']], 'addons' => ['i18n', 'i18n']]));

        $this->expectException(TemplateException::class);
        $this->expectExceptionMessageContaining('variants/demo.json: addons[1] must be the name of an addon of this repository, listed once.');
        new Catalog($this->root)->variant('demo');
    }

    public function test_a_variant_without_ci_is_neither_listed_nor_an_error(): void {
        $this->variantWithChecks('checked', ['kind' => 'lsr']);
        $this->variantWithChecks('plain', null);

        $tester = $this->runCommand(['--json' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(['checked'], array_column($this->listing($tester), 'name'));
    }

    public function test_json_is_an_empty_list_without_checked_variants(): void {
        $this->variantWithChecks('plain', null);

        $tester = $this->runCommand(['--json' => true]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame([], $this->listing($tester));
    }

    public function test_the_table_names_variants_and_their_checks(): void {
        $this->variantWithChecks('alpha', ['kind' => 'laravel', 'wayfinder' => true, 'js' => 'full']);
        $this->variantWithChecks('omega', ['kind' => 'root']);

        putenv('COLUMNS=1000');
        try {
            $display = (string) preg_replace('/\s+/', ' ', $this->runCommand()->getDisplay());
        } finally {
            putenv('COLUMNS');
        }

        self::assertStringContainsString('esoul/template-alpha', $display);
        self::assertStringContainsString('{"wayfinder":true,"js":"full"}', $display);
        self::assertStringContainsString('esoul/template-omega', $display);
        self::assertStringContainsString('root', $display);
    }

    public function test_an_invalid_ci_key_fails_the_command_naming_the_file(): void {
        $this->variantWithChecks('broken', ['kind' => 'ruby']);

        $tester = $this->runCommand(['--json' => true]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('variants/broken.json: "ci".kind must be one of: laravel, lsr, astro, root.', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidChecks(): iterable {
        yield 'not an object' => [['laravel'], '"ci" must be an object.'];
        yield 'null' => [null, '"ci" must be an object.'];
        yield 'no kind' => [['js' => 'full'], '"ci".kind must be one of'];
        yield 'unknown kind' => [['kind' => 'ruby'], '"ci".kind must be one of'];
        yield 'laravel without js' => [['kind' => 'laravel'], '"ci".js must be one of: full, assets.'];
        yield 'laravel with another js' => [['kind' => 'laravel', 'js' => 'all'], '"ci".js must be one of: full, assets.'];
        yield 'wayfinder is not a boolean' => [['kind' => 'laravel', 'js' => 'full', 'wayfinder' => 'yes'], '"ci".wayfinder must be true or false.'];
        yield 'js on lsr' => [['kind' => 'lsr', 'js' => 'full'], 'has the key "js", which a "lsr" variant does not take (allowed: kind)'];
        yield 'env on laravel' => [['kind' => 'laravel', 'js' => 'full', 'env' => ['A' => 'b']], 'has the key "env", which a "laravel" variant does not take'];
        yield 'extra on root' => [['kind' => 'root', 'extra' => ['ls']], 'has the key "extra", which a "root" variant does not take'];
        yield 'unknown key' => [['kind' => 'astro', 'bogus' => 1], 'has the key "bogus", which a "astro" variant does not take (allowed: kind, env, extra)'];
        yield 'env is a list' => [['kind' => 'astro', 'env' => ['A=b']], '"ci".env must be an object of variable names and values.'];
        yield 'env name' => [['kind' => 'astro', 'env' => ['A B' => 'b']], '"ci".env: "A B" is not a variable name.'];
        yield 'env value with a space' => [['kind' => 'astro', 'env' => ['A' => 'b c']], '"ci".env: the value of "A" must be a string of letters, digits and "_.:/@=+,-" only.'];
        yield 'env value is not a string' => [['kind' => 'astro', 'env' => ['A' => 1]], '"ci".env: the value of "A" must be a string'];
        yield 'extra is an object' => [['kind' => 'astro', 'extra' => ['a' => 'ls']], '"ci".extra must be a list of commands.'];
        yield 'extra is empty' => [['kind' => 'astro', 'extra' => ['']], '"ci".extra[0] must be a non-empty command without a double quote, a dollar sign or a backtick.'];
        yield 'extra with a quote' => [['kind' => 'astro', 'extra' => ['ls', 'echo "x"']], '"ci".extra[1] must be a non-empty command'];
        yield 'extra with a dollar' => [['kind' => 'astro', 'extra' => ['echo $HOME']], '"ci".extra[0] must be a non-empty command'];
        yield 'extra with a backtick' => [['kind' => 'astro', 'extra' => ['echo `id`']], '"ci".extra[0] must be a non-empty command'];
    }

    #[DataProvider('invalidChecks')]
    public function test_the_catalog_refuses_an_invalid_ci_key(mixed $ci, string $message): void {
        $this->put('variants/demo.json', (string) json_encode([
            'name' => 'demo',
            'package' => 'esoul/template-demo',
            'description' => 'Demo variant.',
            'layers' => [['layer' => 'base']],
            'ci' => $ci,
        ]));

        try {
            new Catalog($this->root)->variant('demo');
            self::fail('The catalog must refuse ' . json_encode($ci));
        } catch (TemplateException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            self::assertStringContainsString('variants/demo.json', $exception->getMessage());
        }
    }

    public function test_the_catalog_reads_the_checks_of_a_variant(): void {
        $this->variantWithChecks('astro-like', ['kind' => 'astro', 'env' => ['CMS_SOURCE' => 'fixture'], 'extra' => ['pnpm run fixture:check']]);
        $this->variantWithChecks('laravel-like', ['kind' => 'laravel', 'wayfinder' => true, 'js' => 'full']);

        $catalog = new Catalog($this->root);

        self::assertEquals(
            new VariantChecks('astro', env: ['CMS_SOURCE' => 'fixture'], extra: ['pnpm run fixture:check']),
            $catalog->variant('astro-like')->checks,
        );
        self::assertEquals(new VariantChecks('laravel', wayfinder: true, js: 'full'), $catalog->variant('laravel-like')->checks);
    }

    /**
     * The checks every variant of this repository had in the `publishable` map of the `Jenkinsfile` before they moved to the variants
     * (what `templateVariantChecks` of the Jenkins libraries turns into commands): a change here is a change of the variants' CI.
     */
    public function test_every_variant_of_this_repository_declares_the_checks_its_jenkinsfile_used_to_hold(): void {
        $catalog = new Catalog(dirname(__DIR__));

        $actual = [];
        foreach ($catalog->variantNames() as $name) {
            $checks = $catalog->variant($name)->checks;
            self::assertNotNull($checks, $name . ' must declare "ci": a variant without it is neither checked nor published');
            $actual[$name] = $checks->toArray();
        }

        self::assertSame(
            [
                'astro-cms' => ['kind' => 'root'],
                'astro-cms-frontend' => ['kind' => 'astro', 'env' => ['CMS_SOURCE' => 'fixture'], 'extra' => ['pnpm run fixture:check']],
                'astro-ssr' => ['kind' => 'astro'],
                'astro-static' => ['kind' => 'astro'],
                'laravel-cms' => ['kind' => 'laravel', 'wayfinder' => false, 'js' => 'assets'],
                'laravel-filament' => ['kind' => 'laravel', 'wayfinder' => false, 'js' => 'assets'],
                'laravel-inertia' => ['kind' => 'laravel', 'wayfinder' => true, 'js' => 'full'],
                'laravel-inertia-filament' => ['kind' => 'laravel', 'wayfinder' => true, 'js' => 'full'],
                'laravel-lunar' => ['kind' => 'laravel', 'wayfinder' => true, 'js' => 'full'],
                'lsr-inertia' => ['kind' => 'lsr'],
            ],
            $actual,
        );
    }
}
