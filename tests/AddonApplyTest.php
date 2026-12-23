<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\Command\AddonApplyCommand;
use ESoul\AppTemplates\CommandRunner;
use ESoul\AppTemplates\TemplateException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class AddonApplyTest extends AddonTestCase
{
    private const string LAYER = 'layers/addons/pulse/core';

    private function pulse(): void {
        $this->manifest('pulse');
    }

    public function test_files_are_created_kept_or_skipped_without_overwriting(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/config/pulse.php', "<?php\nreturn ['addon'];\n");
        $this->put(self::LAYER . '/files/docs/same.md', "same\n");
        $this->put(self::LAYER . '/files/docs/changed.md', "addon text\n");
        $project = $this->project(['docs/same.md' => "same\n", 'docs/changed.md' => "project text\n"]);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame("<?php\nreturn ['addon'];\n", $this->read($project, 'config/pulse.php'));
        self::assertSame("project text\n", $this->read($project, 'docs/changed.md'));
        $display = $this->display($tester);
        self::assertStringContainsString('Created config/pulse.php', $display);
        self::assertStringContainsString('Kept (differs) docs/changed.md', $display);
        self::assertStringNotContainsString('docs/same.md', $display);
    }

    public function test_executable_bit_of_a_new_file_is_kept(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/bin/run', "#!/bin/sh\n");
        chmod($this->root . '/' . self::LAYER . '/files/bin/run', 0755);
        $project = $this->project();

        $this->applyTo('pulse', $project);

        self::assertTrue(is_executable($project . '/bin/run'));
    }

    public function test_merge_fills_missing_keys_and_keeps_existing_values(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/composer.json', (string) json_encode([
            'require' => ['laravel/pulse' => '^1.4', 'laravel/framework' => '^13.0'],
            'extra' => ['laravel' => ['dont-discover' => ['a/b', 'c/d']]],
            'scripts' => ['post-update-cmd' => ['@php artisan pulse:install']],
        ]));
        $project = $this->project(['composer.json' => (string) json_encode([
            'require' => ['laravel/pulse' => '^1.2', 'php' => '^8.4'],
            'extra' => ['laravel' => ['dont-discover' => ['a/b']]],
            'scripts' => ['post-update-cmd' => 'echo project'],
        ], JSON_PRETTY_PRINT)]);

        $tester = $this->applyTo('pulse', $project);

        $composer = $this->json($project, 'composer.json');
        self::assertSame(['laravel/pulse' => '^1.2', 'php' => '^8.4', 'laravel/framework' => '^13.0'], $composer['require']);
        self::assertSame(['a/b', 'c/d'], $this->jsonAt($project, 'composer.json', 'extra', 'laravel', 'dont-discover'));
        self::assertSame('echo project', $this->jsonAt($project, 'composer.json', 'scripts', 'post-update-cmd'));
        $display = $this->display($tester);
        self::assertStringContainsString('Kept (differs) composer.json (require.laravel/pulse)', $display);
        self::assertStringContainsString('composer.json (scripts.post-update-cmd)', $display);
        self::assertStringContainsString('Merged composer.json', $display);
    }

    public function test_merge_never_overwrites_a_list_of_objects(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/data.json', '{"items": [{"id": 2}]}');
        $project = $this->project(['data.json' => '{"items": [{"id": 1}], "other": 1}']);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame([['id' => 1]], $this->jsonAt($project, 'data.json', 'items'));
        self::assertStringContainsString('Kept (differs) data.json (items)', $this->display($tester));
    }

    public function test_merge_keeps_the_indentation_of_the_file(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/package.json', '{"dependencies": {"x": "^1.0"}, "scripts": {"pulse": "y"}}');
        $this->put(self::LAYER . '/merge/tabs.json', '{"b": {"c": 1}}');
        $this->put(self::LAYER . '/merge/new.json', '{"a": {"b": 1}}');
        $project = $this->project([
            'package.json' => "{\n  \"name\": \"p\",\n  \"scripts\": {\n    \"dev\": \"vite\"\n  }\n}\n",
            'tabs.json' => "{\n\t\"a\": 1\n}\n",
        ]);

        $this->applyTo('pulse', $project);

        self::assertSame(
            "{\n  \"name\": \"p\",\n  \"scripts\": {\n    \"dev\": \"vite\",\n    \"pulse\": \"y\"\n  },\n  \"dependencies\": {\n    \"x\": \"^1.0\"\n  }\n}\n",
            $this->read($project, 'package.json'),
        );
        self::assertSame("{\n\t\"a\": 1,\n\t\"b\": {\n\t\t\"c\": 1\n\t}\n}\n", $this->read($project, 'tabs.json'));
        self::assertSame("{\n    \"a\": {\n        \"b\": 1\n    }\n}\n", $this->read($project, 'new.json'));
    }

    public function test_merge_keeps_slashes_and_unicode_unescaped(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/data.json', '{"url": "https://example.com/a", "text": "žluťoučký"}');
        $project = $this->project(['data.json' => "{\n  \"a\": 1\n}\n"]);

        $this->applyTo('pulse', $project);

        self::assertStringContainsString('"url": "https://example.com/a"', $this->read($project, 'data.json'));
        self::assertStringContainsString('žluťoučký', $this->read($project, 'data.json'));
    }

    public function test_append_adds_missing_lines_only(): void {
        $this->pulse();
        $this->put(self::LAYER . '/append/.env.example', "APP_NAME=Demo\nPULSE_ENABLED=true\n");
        $project = $this->project(['.env.example' => "APP_NAME=Demo\n"]);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame("APP_NAME=Demo\nPULSE_ENABLED=true\n", $this->read($project, '.env.example'));
        self::assertStringContainsString('Appended .env.example', $this->display($tester));
    }

    public function test_yaml_append_puts_entries_into_an_existing_key_that_is_not_last(): void {
        $this->pulse();
        $this->put(self::LAYER . '/append/pnpm-workspace.yaml', "# Pulse needs a newer y.\noverrides:\n    y: ^2\n");
        $project = $this->project([
            'pnpm-workspace.yaml' => "overrides:\n    x: ^1\n\nminimumReleaseAge: 1440\npublicHoistPattern:\n    - a\n",
        ]);

        $this->applyTo('pulse', $project);

        self::assertSame(
            "overrides:\n    x: ^1\n# Pulse needs a newer y.\n    y: ^2\n\nminimumReleaseAge: 1440\npublicHoistPattern:\n    - a\n",
            $this->read($project, 'pnpm-workspace.yaml'),
        );
    }

    public function test_yaml_append_adds_a_missing_key_at_the_end(): void {
        $this->pulse();
        $this->put(self::LAYER . '/append/pnpm-workspace.yaml', "# Pulse needs a newer y.\noverrides:\n    y: ^2\n");
        $project = $this->project(['pnpm-workspace.yaml' => "publicHoistPattern:\n    - a\n"]);

        $this->applyTo('pulse', $project);

        self::assertSame(
            "publicHoistPattern:\n    - a\n# Pulse needs a newer y.\noverrides:\n    y: ^2\n",
            $this->read($project, 'pnpm-workspace.yaml'),
        );
    }

    public function test_a_changed_pnpm_workspace_installs_even_with_package_json_untouched(): void {
        $this->pulse();
        $this->put(self::LAYER . '/append/pnpm-workspace.yaml', "overrides:\n    y: ^2\n");
        $project = $this->project(['package.json' => '{}', 'pnpm-lock.yaml' => "lockfileVersion: '9.0'\n"]);

        $this->applyTo('pulse', $project, install: true);

        self::assertSame([['pnpm', 'install', '--no-frozen-lockfile']], $this->runner->commands);
    }

    public function test_insert_into_php_slot_with_indentation(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/providers/bootstrap/providers.php', "\\App\\Domain\\Providers\\PulseServiceProvider::class,\n");
        $project = $this->project(['bootstrap/providers.php' => "<?php\n\nreturn [\n    App\\A::class,\n    // @esoul-slot providers\n];\n"]);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(
            "<?php\n\nreturn [\n    App\\A::class,\n    // @esoul-addon pulse\n    \\App\\Domain\\Providers\\PulseServiceProvider::class,\n    // @esoul-addon-end pulse\n    // @esoul-slot providers\n];\n",
            $this->read($project, 'bootstrap/providers.php'),
        );
        self::assertStringContainsString('Inserted bootstrap/providers.php (slot providers)', $this->display($tester));
    }

    public function test_insert_into_hash_slot(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/supervisor-programs/docker/Dockerfile', "[program:pulse]\ncommand=php artisan pulse:check\n\nautostart=true\n");
        $project = $this->project(['docker/Dockerfile' => "FROM php\n# @esoul-slot supervisor-programs\nCMD x\n"]);

        $this->applyTo('pulse', $project);

        self::assertSame(
            "FROM php\n# @esoul-addon pulse\n[program:pulse]\ncommand=php artisan pulse:check\n\nautostart=true\n# @esoul-addon-end pulse\n# @esoul-slot supervisor-programs\nCMD x\n",
            $this->read($project, 'docker/Dockerfile'),
        );
    }

    public function test_insert_into_html_comment_slot_keeps_the_closing_syntax(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/addons/README.md', "- [Pulse](docs/pulse.md)\n");
        $project = $this->project(['README.md' => "# P\n\n  <!-- @esoul-slot addons -->\n"]);

        $this->applyTo('pulse', $project);

        self::assertSame(
            "# P\n\n  <!-- @esoul-addon pulse -->\n  - [Pulse](docs/pulse.md)\n  <!-- @esoul-addon-end pulse -->\n  <!-- @esoul-slot addons -->\n",
            $this->read($project, 'README.md'),
        );
    }

    public function test_insert_into_a_vue_template_slot(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/user-menu/menu.vue', "<Link href=\"/pulse\">Pulse</Link>\n");
        $project = $this->project(['menu.vue' => "<template>\n    <div>\n        <!-- @esoul-slot user-menu -->\n        <button>Out</button>\n    </div>\n</template>\n"]);

        $this->applyTo('pulse', $project);

        self::assertSame(
            "<template>\n    <div>\n        <!-- @esoul-addon pulse -->\n        <Link href=\"/pulse\">Pulse</Link>\n        <!-- @esoul-addon-end pulse -->\n        <!-- @esoul-slot user-menu -->\n        <button>Out</button>\n    </div>\n</template>\n",
            $this->read($project, 'menu.vue'),
        );
    }

    public function test_two_slots_of_one_file_each_get_the_block_once(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/first/app.php', "one();\n");
        $this->put(self::LAYER . '/insert/second/app.php', "two();\n");
        $project = $this->project(['app.php' => "<?php\n// @esoul-slot first\nmiddle();\n// @esoul-slot second\n"]);

        $this->applyTo('pulse', $project);
        $once = $this->read($project, 'app.php');
        $tester = $this->applyTo('pulse', $project);

        self::assertSame(
            "<?php\n// @esoul-addon pulse\none();\n// @esoul-addon-end pulse\n// @esoul-slot first\nmiddle();\n// @esoul-addon pulse\ntwo();\n// @esoul-addon-end pulse\n// @esoul-slot second\n",
            $once,
        );
        self::assertSame($once, $this->read($project, 'app.php'));
        self::assertStringContainsString('Skipped app.php (slot first, block exists)', $this->display($tester));
    }

    public function test_insert_skips_when_the_block_exists_even_if_the_project_edited_it(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/providers/p.php', "A::class,\n");
        $edited = "[\n    // @esoul-addon pulse\n    Edited::class,\n    // @esoul-addon-end pulse\n    // @esoul-slot providers\n]\n";
        $project = $this->project(['p.php' => $edited]);

        $this->applyTo('pulse', $project);

        self::assertSame($edited, $this->read($project, 'p.php'));
    }

    public function test_a_block_of_another_addon_does_not_count(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/providers/p.php', "A::class,\n");
        $project = $this->project(['p.php' => "// @esoul-addon pulse-extra\n// @esoul-slot providers\n"]);

        $this->applyTo('pulse', $project);

        self::assertStringContainsString("// @esoul-addon pulse\nA::class,\n// @esoul-addon-end pulse\n// @esoul-slot providers", $this->read($project, 'p.php'));
    }

    public function test_missing_slot_refuses_before_writing_and_names_the_changelog_entry(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/new.txt', 'new');
        $this->put(self::LAYER . '/insert/providers/bootstrap/providers.php', "A::class,\n");
        $this->put('CHANGELOG.md', "# Changelog\n\n## Unreleased\n\n### 2026-11-28: Add addon slots\n\nAffects: layer `laravel/base`.\n\nAdds slot `providers` to `bootstrap/providers.php`.\n\n### 2026-11-20: Older\n\nNothing.\n");
        $project = $this->project(['bootstrap/providers.php' => "<?php\nreturn [];\n"]);
        $before = $this->snapshot($project);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        $display = $this->display($tester);
        self::assertStringContainsString('slot "providers" is missing in bootstrap/providers.php', $display);
        self::assertStringContainsString('"Add addon slots"', $display);
        self::assertSame($before, $this->snapshot($project));
    }

    public function test_missing_slot_without_a_changelog_entry_still_refuses(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/providers/missing.php', "A::class,\n");
        $project = $this->project();

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('slot "providers" is missing in missing.php', $this->display($tester));
    }

    public function test_duplicate_slot_line_is_an_error(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/providers/p.php', "A::class,\n");
        $project = $this->project(['p.php' => "// @esoul-slot providers\nx\n// @esoul-slot providers\n"]);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('slot "providers" appears on 2 lines of p.php', $this->display($tester));
    }

    public function test_slot_names_are_word_bounded(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/routes/r.php', "a();\n");
        $project = $this->project(['r.php' => "// @esoul-slot routes-extra\n// @esoul-slot routes\n"]);

        $this->applyTo('pulse', $project);

        self::assertSame("// @esoul-slot routes-extra\n// @esoul-addon pulse\na();\n// @esoul-addon-end pulse\n// @esoul-slot routes\n", $this->read($project, 'r.php'));
    }

    public function test_project_changes_are_kept_and_the_addon_part_is_added(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/config/pulse.php', "addon\n");
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4"}, "scripts": {"post-update-cmd": ["pulse"]}}');
        $this->put(self::LAYER . '/insert/providers/bootstrap/providers.php', "Pulse::class,\n");
        $project = $this->project([
            'config/pulse.php' => "project edit\n",
            'composer.json' => "{\n  \"require\": {\n    \"vendor/own\": \"^2.0\"\n  },\n  \"scripts\": {\n    \"post-update-cmd\": [\"mine\"]\n  }\n}\n",
            'bootstrap/providers.php' => "return [\n    Own::class,\n    // @esoul-slot providers\n];\n",
        ]);

        $this->applyTo('pulse', $project);

        self::assertSame("project edit\n", $this->read($project, 'config/pulse.php'));
        self::assertSame(['vendor/own' => '^2.0', 'laravel/pulse' => '^1.4'], $this->jsonAt($project, 'composer.json', 'require'));
        self::assertSame(['mine', 'pulse'], $this->jsonAt($project, 'composer.json', 'scripts', 'post-update-cmd'));
        self::assertStringContainsString("Own::class,\n    // @esoul-addon pulse\n    Pulse::class,", $this->read($project, 'bootstrap/providers.php'));
    }

    public function test_applying_twice_changes_nothing(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/config/pulse.php', "addon\n");
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4"}}');
        $this->put(self::LAYER . '/merge/esoul-guidelines.json', '{"layers": ["package/pulse"]}');
        $this->put(self::LAYER . '/append/.env.example', "PULSE=1\n");
        $this->put(self::LAYER . '/insert/providers/p.php', "Pulse::class,\n");
        $project = $this->project([
            'composer.json' => "{\n  \"name\": \"p/p\"\n}\n",
            'esoul-guidelines.json' => "{\n    \"layers\": [\"general\"]\n}\n",
            '.env.example' => "APP=1\n",
            'p.php' => "    // @esoul-slot providers\n",
        ]);

        $this->applyTo('pulse', $project);
        $first = $this->snapshot($project);
        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame($first, $this->snapshot($project));
        self::assertStringNotContainsString('Created', $this->display($tester));
        self::assertStringNotContainsString('Merged', $this->display($tester));
        self::assertStringNotContainsString('Inserted', $this->display($tester));
    }

    public function test_undeclared_variant_is_refused_naming_the_supported_variants(): void {
        $this->put('variants/other.json', (string) json_encode(['name' => 'other', 'package' => 'esoul/template-other', 'description' => 'x', 'layers' => [['layer' => 'base']]]));
        $this->manifest('pulse', ['demo' => ['addons/pulse/core'], 'other' => ['addons/pulse/core']]);
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $project = $this->project(variant: 'astro-static');

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        $display = $this->display($tester);
        self::assertStringContainsString('does not support variant "astro-static"', $display);
        self::assertStringContainsString('demo, other', $display);
        self::assertFileDoesNotExist($project . '/a.txt');
    }

    public function test_project_without_a_record_is_refused(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $this->put('project/composer.json', '{}');

        $tester = $this->applyTo('pulse', $this->root . '/project');

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('has no .esoul/template.json', $this->display($tester));
        self::assertFileDoesNotExist($this->root . '/project/a.txt');
    }

    public function test_record_lists_an_addon_of_the_repository_once(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $project = $this->project();

        $this->applyTo('pulse', $project);
        $this->applyTo('pulse', $project);

        self::assertSame(
            "{\n    \"variant\": \"demo\",\n    \"commit\": \"abc1234\",\n    \"declined\": [],\n    \"addons\": [\n        {\n            \"name\": \"pulse\"\n        }\n    ]\n}\n",
            $this->read($project, '.esoul/template.json'),
        );
    }

    public function test_record_of_an_external_addon_has_source_and_commit_and_replaces_the_entry(): void {
        $this->put('ext/addon.json', (string) json_encode(['name' => 'acme', 'description' => 'x', 'variants' => ['demo' => ['own']], 'steps' => ['Set ACME_KEY']]));
        $this->put('ext/layers/own/files/acme.txt', 'acme');
        $commit = $this->commitAll('ext');
        $project = $this->project();
        $this->put('project/.esoul/template.json', (string) json_encode(['variant' => 'demo', 'commit' => self::COMMIT, 'declined' => [], 'addons' => [['name' => 'acme', 'source' => 'old', 'commit' => 'old'], ['name' => 'pulse']]]));

        $tester = $this->applyTo($this->root . '/ext', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame(
            [['name' => 'acme', 'source' => $this->root . '/ext', 'commit' => $commit], ['name' => 'pulse']],
            $this->jsonAt($project, '.esoul/template.json', 'addons'),
        );
        self::assertSame('acme', $this->read($project, 'acme.txt'));
        self::assertStringContainsString('Set ACME_KEY', $this->display($tester));
    }

    public function test_external_addon_from_a_plain_directory_records_no_commit(): void {
        $this->put('ext/addon.json', (string) json_encode(['name' => 'acme', 'description' => 'x', 'variants' => ['demo' => ['own']]]));
        $this->put('ext/layers/own/files/acme.txt', 'acme');
        $project = $this->project();

        $this->applyTo($this->root . '/ext', $project);

        self::assertSame([['name' => 'acme', 'source' => $this->root . '/ext']], $this->jsonAt($project, '.esoul/template.json', 'addons'));
    }

    public function test_external_addon_is_cloned_from_a_git_url(): void {
        $this->put('ext/addon.json', (string) json_encode(['name' => 'acme', 'description' => 'x', 'variants' => ['demo' => ['own']]]));
        $this->put('ext/layers/own/files/acme.txt', 'acme');
        $commit = $this->commitAll('ext');
        $project = $this->project();
        $url = 'file://' . $this->root . '/ext';

        $tester = $this->applyTo($url, $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame([['name' => 'acme', 'source' => $url, 'commit' => $commit]], $this->jsonAt($project, '.esoul/template.json', 'addons'));
        self::assertSame('acme', $this->read($project, 'acme.txt'));
    }

    public function test_addon_placeholder_becomes_the_source_of_an_external_addon(): void {
        $this->put('ext/addon.json', (string) json_encode(['name' => 'acme', 'description' => 'x', 'variants' => ['demo' => ['own']]]));
        $this->put('ext/layers/own/merge/esoul-guidelines.json', '{"sources": [{"name": "acme", "url": "@addon"}], "list": ["@addon"]}');
        $project = $this->project(['esoul-guidelines.json' => '{"layers": ["general"]}']);

        $this->applyTo($this->root . '/ext', $project);

        $config = $this->json($project, 'esoul-guidelines.json');
        self::assertSame([['name' => 'acme', 'url' => $this->root . '/ext']], $config['sources']);
        self::assertSame([$this->root . '/ext'], $config['list']);
    }

    public function test_install_steps_update_only_the_added_packages(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4", "php": "^8.4", "ext-json": "*", "vendor/own": "^1"}, "require-dev": {"vendor/dev": "^1"}}');
        $this->put(self::LAYER . '/merge/package.json', '{"dependencies": {"x": "^1"}}');
        $project = $this->project([
            'composer.json' => '{"require": {"vendor/own": "^1"}}',
            'composer.lock' => '{"packages": [{"name": "Vendor/Own"}], "packages-dev": []}',
            'package.json' => '{}',
            'pnpm-lock.yaml' => '',
            'esoul-guidelines.json' => '{"layers": ["general"]}',
        ]);

        $tester = $this->applyTo('pulse', $project, install: true);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(['composer', 'update', 'laravel/pulse', 'vendor/dev', '-W'], $this->runner->commands[0]);
        self::assertSame(['pnpm', 'install', '--no-frozen-lockfile'], $this->runner->commands[1]);
        self::assertSame('sync', $this->runner->commands[2][2]);
        self::assertSame('--no-interaction', $this->runner->commands[2][3]);
        self::assertCount(3, $this->runner->commands);
    }

    public function test_no_install_lists_the_commands_it_leaves_out(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/package.json', '{"dependencies": {"x": "^1"}}');
        $project = $this->project([
            'package.json' => '{}',
            'pnpm-lock.yaml' => '',
            'esoul-guidelines.json' => '{"layers": ["general"]}',
        ]);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame([], $this->runner->commands);
        $display = $this->display($tester);
        self::assertStringContainsString('Not run (--no-install): pnpm install', $display);
        self::assertStringContainsString('fake-guidelines sync --no-interaction', $display);
    }

    public function test_install_steps_need_lock_files_and_changes(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4"}}');
        $project = $this->project(['composer.json' => '{}']);

        $this->applyTo('pulse', $project, install: true);

        self::assertSame([], $this->runner->commands);
    }

    public function test_a_repeated_run_finishes_an_install_that_failed(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4", "vendor/own": "^1"}}');
        $this->put(self::LAYER . '/merge/package.json', '{"dependencies": {"x": "^1", "@scope/y": "^2"}, "devDependencies": {"z": "^3"}}');
        $lock = "lockfileVersion: '9.0'\n\nimporters:\n\n  .:\n    dependencies:\n      x:\n        specifier: ^1\n        version: 1.0.0\n\n  other:\n    dependencies:\n      z:\n        specifier: ^3\n        version: 3.0.0\n\npackages:\n  z@3.0.0: {}\n";
        $project = $this->project([
            'composer.json' => '{}',
            'composer.lock' => '{"packages": [{"name": "vendor/own"}], "packages-dev": []}',
            'package.json' => '{}',
            'pnpm-lock.yaml' => $lock,
        ]);

        // The first run wrote the files, then its install failed: the second run adds nothing but still has to install.
        $this->applyTo('pulse', $project);
        $tester = $this->applyTo('pulse', $project, install: true);

        self::assertStringContainsString('Nothing to change', $this->display($tester));
        self::assertSame([['composer', 'update', 'laravel/pulse', '-W'], ['pnpm', 'install', '--no-frozen-lockfile']], $this->runner->commands);
    }

    public function test_a_repeated_run_installs_nothing_when_everything_is_locked(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4"}}');
        $this->put(self::LAYER . '/merge/package.json', '{"dependencies": {"@scope/y": "^2"}}');
        $project = $this->project([
            'composer.json' => '{}',
            'composer.lock' => '{"packages": [], "packages-dev": [{"name": "laravel/pulse"}]}',
            'package.json' => '{}',
            'pnpm-lock.yaml' => "importers:\n  .:\n    dependencies:\n      '@scope/y':\n        specifier: ^2\n        version: 2.0.0\n",
        ]);

        $this->applyTo('pulse', $project);
        $this->applyTo('pulse', $project, install: true);

        self::assertSame([], $this->runner->commands);
    }

    public function test_scalar_entries_of_pnpm_locks_count_as_locked(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/package.json', '{"dependencies": {"x": "^1", "@scope/y": "^2"}}');
        $locks = [
            'lockfile v5' => "lockfileVersion: 5.4\n\ndependencies:\n  x: 1.0.0\n  '@scope/y': 2.0.0\n\npackages:\n  /x/1.0.0: {}\n",
            'importer with versions' => "lockfileVersion: '6.0'\n\nimporters:\n  .:\n    dependencies:\n      x: 1.0.0\n      '@scope/y': 2.0.0\n",
        ];
        foreach ($locks as $label => $lock) {
            $this->runner->commands = [];
            $project = $this->project(['package.json' => '{}', 'pnpm-lock.yaml' => $lock]);
            $this->applyTo('pulse', $project);
            $this->applyTo('pulse', $project, install: true);

            self::assertSame([], $this->runner->commands, $label);
        }
    }

    public function test_a_repeated_run_installs_a_package_that_was_locked_but_not_installed(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4", "vendor/own": "^1"}}');
        $this->put(self::LAYER . '/merge/package.json', '{"dependencies": {"@scope/y": "^2"}}');
        $project = $this->project([
            'composer.json' => '{}',
            // Composer wrote the lock, then the install failed: vendor/ lacks laravel/pulse.
            'composer.lock' => '{"packages": [{"name": "laravel/pulse"}, {"name": "vendor/own"}], "packages-dev": []}',
            'vendor/composer/installed.json' => '{"packages": [{"name": "vendor/own"}]}',
            'package.json' => '{}',
            'pnpm-lock.yaml' => "importers:\n  .:\n    dependencies:\n      '@scope/y':\n        specifier: ^2\n        version: 2.0.0\n",
            'node_modules/.modules.yaml' => "{}\n",
        ]);

        $this->applyTo('pulse', $project);
        $this->applyTo('pulse', $project, install: true);

        self::assertSame([['composer', 'update', 'laravel/pulse', '-W'], ['pnpm', 'install', '--no-frozen-lockfile']], $this->runner->commands);
    }

    public function test_a_relative_project_path_gets_an_absolute_project_installer(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $this->project(['esoul-guidelines.json' => '{}', 'vendor/bin/esoul-guidelines' => "<?php\n"]);

        $cwd = (string) getcwd();
        chdir($this->root);
        try {
            $this->applyTo('pulse', 'project', install: true);
        } finally {
            chdir($cwd);
        }

        self::assertCount(1, $this->runner->commands);
        self::assertSame(realpath($this->root) . '/project/vendor/bin/esoul-guidelines', $this->runner->commands[0][1]);
    }

    public function test_a_file_and_an_append_below_it_are_refused_before_writing(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/tool', "#!/bin/sh\n");
        $this->put(self::LAYER . '/append/tool/config', "x\n");
        $project = $this->project();

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('conflicts with tool', $this->display($tester));
        self::assertFileDoesNotExist($project . '/tool');
        self::assertSame(['.esoul/template.json'], array_keys($this->snapshot($project)));
    }

    public function test_a_file_of_the_project_cannot_be_a_directory_of_the_addon(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/tool/config', 'x');
        $project = $this->project(['tool' => 'a file']);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('tool is a file', $this->display($tester));
        self::assertSame('a file', $this->read($project, 'tool'));
    }

    public function test_independent_files_in_one_directory_are_not_a_conflict(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/tool/a', 'a');
        $this->put(self::LAYER . '/files/tool/b', 'b');
        $this->put(self::LAYER . '/files/tool.md', 'c');
        $project = $this->project();

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($project . '/tool/b');
        self::assertFileExists($project . '/tool.md');
    }

    public function test_an_append_to_a_new_executable_keeps_its_executable_bit(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/bin/task', "#!/bin/sh\n");
        chmod($this->root . '/' . self::LAYER . '/files/bin/task', 0755);
        $this->put(self::LAYER . '/append/bin/task', "echo done\n");
        $project = $this->project();

        $this->applyTo('pulse', $project);

        self::assertSame("#!/bin/sh\necho done\n", $this->read($project, 'bin/task'));
        self::assertTrue(is_executable($project . '/bin/task'));
    }

    public function test_a_path_that_leaves_the_project_is_refused(): void {
        $this->pulse();
        $this->put(self::LAYER . '/append/..\\outside.txt', "x\n");
        $project = $this->project();

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('not a path inside the project', $this->display($tester));
        self::assertFileDoesNotExist($this->root . '/outside.txt');
    }

    public function test_a_symlink_in_the_project_cannot_lead_a_write_out_of_it(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/linked/new.txt', 'x');
        $this->put('outside/keep.txt', 'k');
        $project = $this->project();
        symlink($this->root . '/outside', $project . '/linked');

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('resolves outside the project', $this->display($tester));
        self::assertFileDoesNotExist($this->root . '/outside/new.txt');
    }

    public function test_a_slot_inside_an_inserted_block_does_not_hide_the_block(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/providers/p.php', "A::class,\n// @esoul-slot child\n");
        $project = $this->project(['p.php' => "[\n    // @esoul-slot providers\n]\n"]);

        $this->applyTo('pulse', $project);
        $once = $this->read($project, 'p.php');
        $tester = $this->applyTo('pulse', $project);

        self::assertSame($once, $this->read($project, 'p.php'));
        self::assertSame(1, substr_count($once, '@esoul-addon pulse'));
        self::assertStringContainsString('Skipped p.php (slot providers, block exists)', $this->display($tester));
    }

    public function test_a_block_of_another_addon_between_the_slot_and_ours_does_not_hide_ours(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/providers/p.php', "A::class,\n");
        $project = $this->project(['p.php' => "// @esoul-addon pulse\nA::class,\n// @esoul-addon-end pulse\n// @esoul-addon other\n// @esoul-slot inner\n// @esoul-addon-end other\n// @esoul-slot providers\n"]);

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(1, substr_count($this->read($project, 'p.php'), '@esoul-addon pulse'));
        self::assertStringContainsString('block exists', $this->display($tester));
    }

    public function test_a_slot_between_the_block_and_the_slot_still_separates_two_slots(): void {
        $this->pulse();
        $this->put(self::LAYER . '/insert/second/p.php', "B();\n");
        $project = $this->project(['p.php' => "// @esoul-addon pulse\nA();\n// @esoul-addon-end pulse\n// @esoul-slot first\n// @esoul-slot second\n"]);

        $this->applyTo('pulse', $project);

        self::assertSame(2, substr_count($this->read($project, 'p.php'), '@esoul-addon pulse'));
    }

    public function test_project_guidelines_installer_is_preferred(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $project = $this->project(['esoul-guidelines.json' => '{}', 'vendor/bin/esoul-guidelines' => "<?php\n"]);

        $this->applyTo('pulse', $project, install: true);

        self::assertSame($project . '/vendor/bin/esoul-guidelines', $this->runner->commands[0][1]);
    }

    public function test_no_install_runs_nothing(): void {
        $this->pulse();
        $this->put(self::LAYER . '/merge/composer.json', '{"require": {"laravel/pulse": "^1.4"}}');
        $project = $this->project(['composer.json' => '{}', 'composer.lock' => '{}', 'esoul-guidelines.json' => '{}']);

        $this->applyTo('pulse', $project);

        self::assertSame([], $this->runner->commands);
    }

    public function test_steps_are_printed_after_the_report(): void {
        $this->manifest('pulse', extra: ['steps' => ['php artisan migrate', 'Set PULSE_KEY']]);
        $this->put(self::LAYER . '/files/a.txt', 'a');

        $display = $this->display($this->applyTo('pulse', $this->project()));

        self::assertStringContainsString('Next steps', $display);
        self::assertGreaterThan(strpos($display, 'Created'), strpos($display, 'php artisan migrate'));
        self::assertStringContainsString('Set PULSE_KEY', $display);
    }

    public function test_warns_when_the_changelog_changed_since_the_project_commit(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $this->put('CHANGELOG.md', "# Changelog\n");
        $old = $this->commitAll('');
        $this->put('CHANGELOG.md', "# Changelog\n\nnew entry\n");
        $this->git($this->root, 'add', '-A');
        $this->git($this->root, 'commit', '-q', '-m', 'changelog');
        $project = $this->project();
        $this->put('project/.esoul/template.json', (string) json_encode(['variant' => 'demo', 'commit' => $old, 'declined' => []]));

        $tester = $this->applyTo('pulse', $project);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('CHANGELOG.md changed since', $this->display($tester));
        self::assertFileExists($project . '/a.txt');
    }

    public function test_warns_when_the_project_commit_is_unknown_here(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $this->commitAll('');
        $project = $this->project();

        $tester = $this->applyTo('pulse', $project);

        self::assertStringContainsString('is unknown in this checkout', $this->display($tester));
        self::assertFileExists($project . '/a.txt');
    }

    public function test_no_warning_when_the_changelog_is_unchanged(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $old = $this->commitAll('');
        $this->put('other.txt', 'x');
        $this->git($this->root, 'add', '-A');
        $this->git($this->root, 'commit', '-q', '-m', 'other');
        $project = $this->project();
        $this->put('project/.esoul/template.json', (string) json_encode(['variant' => 'demo', 'commit' => $old, 'declined' => []]));

        $tester = $this->applyTo('pulse', $project);

        self::assertStringNotContainsString('CHANGELOG', $this->display($tester));
        self::assertStringNotContainsString('unknown', $this->display($tester));
    }

    public function test_command_reports_a_failing_install_step_after_applying(): void {
        $this->pulse();
        $this->put(self::LAYER . '/files/a.txt', 'a');
        $project = $this->project(['esoul-guidelines.json' => '{}']);
        $runner = new class implements CommandRunner {
            public function run(array $command, string $directory): void {
                throw new TemplateException('boom');
            }
        };

        $tester = new CommandTester(new AddonApplyCommand($this->root, $runner));
        $tester->execute(['addon' => 'pulse', 'project' => $project]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('applied and recorded, but an install step failed: boom', $this->display($tester));
        self::assertFileExists($project . '/a.txt');
    }
}
