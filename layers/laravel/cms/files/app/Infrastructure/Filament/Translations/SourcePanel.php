<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Translations;

use App\Domain\Cms\Blocks\BlockCatalogue;
use App\Domain\Cms\Blocks\BlockFieldType;
use App\Infrastructure\Filament\CmsAdmin;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\SharedBlock;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;

/**
 * Beside the form of a translation: the default language's version, read-only, block by block in the same order, with the
 * time it was last saved (ADR-0012 Decision 5).
 */
final class SourcePanel
{
    public static function make(): Section
    {
        return Section::make('Source')
            ->description(static fn (Page|SharedBlock|null $record): ?string => self::description($record))
            ->collapsible()
            ->visible(static fn (Page|SharedBlock|null $record): bool => self::source($record) !== null)
            ->schema(static fn (Page|SharedBlock|null $record): array => self::entries(self::source($record)));
    }

    /** The default language's version of a translation; null for the default language's version, or with one language. */
    public static function source(Page|SharedBlock|null $record): Page|SharedBlock|null
    {
        if ($record === null || ! $record->exists || ! CmsAdmin::isMultilingual()) {
            return null;
        }

        $translations = Translations::of($record);

        return $translations->translates($record) ? $translations->source() : null;
    }

    private static function description(Page|SharedBlock|null $record): ?string
    {
        $source = self::source($record);

        return $source === null ? null : TranslationSwitcher::languageName($source->locale) . ', saved ' . $source->updated_at?->format('j M Y H:i');
    }

    /** @return list<TextEntry> */
    private static function entries(Page|SharedBlock|null $source): array
    {
        if ($source === null) {
            return [];
        }

        $entries = $source instanceof Page
            ? [
                TextEntry::make('source_title')->label('Title')->state($source->title),
                TextEntry::make('source_description')->label('Description')->state($source->description)->placeholder('—'),
            ]
            : [TextEntry::make('source_name')->label('Name')->state($source->name)];

        foreach (array_values($source->blocks ?? []) as $index => $block) {
            $type = is_array($block) && is_string($block['type'] ?? null) ? $block['type'] : 'block';
            $entries[] = TextEntry::make("source_block_{$index}")
                ->label('Block ' . ($index + 1) . " ({$type})")
                ->state(self::texts(is_array($block) ? $block : []))
                ->listWithLineBreaks()
                ->placeholder('—');
        }

        return $entries;
    }

    /**
     * The texts of a block, as the editor translates them (its text fields; a shared block by its name).
     *
     * @param  array<array-key, mixed>  $block
     * @return list<string>
     */
    private static function texts(array $block): array
    {
        $data = is_array($block['data'] ?? null) ? $block['data'] : [];
        $type = is_string($block['type'] ?? null) ? resolve(BlockCatalogue::class)->find($block['type']) : null;

        if ($type?->name === BlockCatalogue::SHARED) {
            $name = SharedBlock::query()->where('translation_key', $data['shared_block'] ?? null)->value('name');

            return ['Shared block: ' . (is_string($name) ? $name : 'missing')];
        }

        $texts = [];

        foreach ($type->fields ?? [] as $field) {
            $value = $data[$field->name] ?? null;

            if (in_array($field->type, [BlockFieldType::Text, BlockFieldType::Textarea], true) && is_string($value) && $value !== '') {
                $texts[] = $value;
            }
        }

        return $texts;
    }
}
