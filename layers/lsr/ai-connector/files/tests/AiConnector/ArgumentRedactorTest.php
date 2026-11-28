<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Services\AiConnector\ArgumentRedactor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ArgumentRedactor::class)]
final class ArgumentRedactorTest extends TestCase
{
    #[Test]
    public function values_under_sensitive_keys_are_replaced_at_any_depth(): void {
        $redacted = new ArgumentRedactor()->redact([
            'title'  => 'Home',
            'Password' => 'hunter2',
            'nested' => ['api_key' => 'abc', 'access_token' => 'xyz', 'ok' => 1],
        ]);

        self::assertSame('Home', $redacted['title']);
        self::assertSame(ArgumentRedactor::REDACTED, $redacted['Password']);
        self::assertSame(['api_key' => ArgumentRedactor::REDACTED, 'access_token' => ArgumentRedactor::REDACTED, 'ok' => 1], $redacted['nested']);
    }

    #[Test]
    public function long_strings_are_cut_and_objects_are_not_serialized(): void {
        $redacted = new ArgumentRedactor(10)->redact(['image' => str_repeat('A', 50), 'object' => new stdClass(), 'null' => null]);

        self::assertIsString($redacted['image']);
        self::assertStringStartsWith('AAAAAAAAAA...[truncated 40 characters]', $redacted['image']);
        self::assertSame('[stdClass]', $redacted['object']);
        self::assertNull($redacted['null']);
    }

    #[Test]
    public function nesting_is_limited(): void {
        $deep = ['a' => ['b' => ['c' => 'x']]];

        self::assertSame(['a' => ['b' => '[nested]']], new ArgumentRedactor(200, 1)->redact($deep));
    }
}
