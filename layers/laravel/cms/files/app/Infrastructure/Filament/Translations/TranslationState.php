<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Translations;

/** Where a page or shared block stands in one language of its sites (ADR-0012 Decision 5). */
enum TranslationState: string
{
    /** It has a version in the language (the default language's version is the source). */
    case Translated = 'translated';
    /** It has a version in the language, saved before the default language's version last was. */
    case Outdated = 'outdated';
    /** No version in the language: the site shows the default language's version there. */
    case FallsBack = 'falls_back';
    /** No version in the language, and the default language's page is not offered in the others. */
    case NotOffered = 'not_offered';
    /** No version in the language and none in the default language to fall back to. */
    case Missing = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::Translated => 'translated',
            self::Outdated => 'outdated',
            self::FallsBack => 'falls back',
            self::NotOffered => 'not offered',
            self::Missing => 'missing',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Translated => 'success',
            self::Outdated => 'warning',
            self::FallsBack => 'info',
            self::NotOffered => 'gray',
            self::Missing => 'danger',
        };
    }

    /** Whether the language has a version of its own. */
    public function exists(): bool
    {
        return $this === self::Translated || $this === self::Outdated;
    }
}
