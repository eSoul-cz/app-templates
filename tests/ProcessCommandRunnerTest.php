<?php

declare(strict_types=1);

namespace ESoul\AppTemplates\Tests;

use ESoul\AppTemplates\ProcessCommandRunner;
use ESoul\AppTemplates\TemplateException;
use PHPUnit\Framework\TestCase;

final class ProcessCommandRunnerTest extends TestCase
{
    public function test_a_command_that_exceeds_the_timeout_is_a_template_exception(): void {
        $runner = new ProcessCommandRunner(0.2);

        try {
            $runner->run([PHP_BINARY, '-r', 'sleep(10);'], sys_get_temp_dir());
            self::fail('Expected a TemplateException.');
        } catch (TemplateException $e) {
            self::assertStringContainsString('timed out', $e->getMessage());
        }
    }

    public function test_a_failing_command_is_a_template_exception(): void {
        $runner = new ProcessCommandRunner();

        try {
            $runner->run([PHP_BINARY, '-r', 'exit(3);'], sys_get_temp_dir());
            self::fail('Expected a TemplateException.');
        } catch (TemplateException $e) {
            self::assertStringContainsString('(exit 3)', $e->getMessage());
        }
    }
}
