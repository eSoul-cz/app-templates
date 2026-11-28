<?php

declare(strict_types=1);

namespace Tests\AiConnector;

use App\Services\Ui\Messages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Messages::class)]
final class ConsentMessagesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function locales(): iterable {
        yield 'cs' => ['cs'];
        yield 'en' => ['en'];
    }

    #[Test]
    #[DataProvider('locales')]
    public function the_consent_intro_uses_named_placeholders(string $locale): void {
        $intro = Messages::group($locale, 'consent')['intro'];

        self::assertStringContainsString('{client}', $intro);
        self::assertStringContainsString('{app}', $intro);
        self::assertStringNotContainsString('%s', $intro, 'sequential placeholders would substitute into a client name');
    }
}
