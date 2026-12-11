<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class SignInLangFilesTest extends TestCase
{
    public function test_every_locale_has_the_same_keys_as_english(): void
    {
        $english = $this->keysOf('en');

        foreach (['cs'] as $locale) {
            $this->assertEqualsCanonicalizing($english, $this->keysOf($locale), "lang/{$locale}/sign-in.php differs from lang/en/sign-in.php");
        }
    }

    public function test_every_text_the_pages_ask_for_exists(): void
    {
        $keys = [];

        foreach (File::allFiles(resource_path('js')) as $file) {
            if (in_array($file->getExtension(), ['vue', 'ts'], true) && ! str_ends_with($file->getFilename(), '.test.ts')) {
                preg_match_all("/\\bt\\(\\s*'(sign-in\\.[a-z_.]+)'/", $file->getContents(), $matches);
                $keys = [...$keys, ...$matches[1]];
            }
        }

        $this->assertNotEmpty($keys);

        foreach (array_unique($keys) as $key) {
            $path = 'sign-in.ui.' . substr($key, strlen('sign-in.'));

            foreach (['en', 'cs'] as $locale) {
                $this->assertNotSame($path, trans($path, [], $locale), "{$key} is missing in lang/{$locale}/sign-in.php");
            }
        }
    }

    /** @return list<string> */
    private function keysOf(string $locale): array
    {
        /** @var array<string, mixed> $lines */
        $lines = require lang_path($locale . '/sign-in.php');

        return array_keys(Arr::dot($lines));
    }
}
