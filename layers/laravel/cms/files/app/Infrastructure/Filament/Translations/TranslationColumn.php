<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Translations;

use App\Infrastructure\Filament\CmsAdmin;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\SharedBlock;
use Filament\Tables\Columns\TextColumn;

/** The status of a page or shared block in each language of its sites, for the lists (ADR-0012 Decision 5). */
final class TranslationColumn
{
    public static function make(): TextColumn
    {
        return TextColumn::make('translations')
            ->label('Languages')
            ->badge()
            ->state(static function (Page|SharedBlock $record): array {
                $badges = [];

                foreach (Translations::of($record)->states() as $locale => $state) {
                    $badges[] = "{$locale}: {$state->label()}";
                }

                return $badges;
            })
            ->color(static function (string $state): string {
                foreach (TranslationState::cases() as $case) {
                    if (str_ends_with($state, ": {$case->label()}")) {
                        return $case->color();
                    }
                }

                return 'gray';
            })
            ->visible(static fn (): bool => CmsAdmin::isMultilingual());
    }
}
