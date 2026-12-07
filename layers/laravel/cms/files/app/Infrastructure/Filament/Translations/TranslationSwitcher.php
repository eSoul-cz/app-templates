<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Translations;

use App\Domain\Cms\InvalidPageContent;
use App\Domain\Cms\InvalidSharedBlock;
use App\Domain\Cms\RevisionSource;
use App\Domain\CQRS\Command\Cms\SavePageCommand;
use App\Domain\CQRS\Command\Cms\SaveSharedBlockCommand;
use App\Infrastructure\Filament\CmsAdmin;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\SharedBlock;
use App\Infrastructure\Models\SiteLocale;
use App\Infrastructure\Models\User;
use Closure;
use Esoul\LaravelCqrs\Facades\CommandBus;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;
use Locale;

/**
 * The language switcher in the header of a page or shared block (ADR-0012 Decision 5): `Czech · English (falls back) ·
 * German (missing)`. A language with a version opens it; a language without one offers **Translate to …**, which creates
 * the version from the default language's one (blocks copied, title and slug suggested, not published) and opens it.
 * Nothing appears while there is one language.
 */
final class TranslationSwitcher
{
    /**
     * @param  Closure(Page|SharedBlock): string  $editUrl
     * @return list<Action>
     */
    public static function actions(Page|SharedBlock $record, Closure $editUrl): array
    {
        if ( ! CmsAdmin::isMultilingual()) {
            return [];
        }

        $translations = Translations::of($record);
        $actions = [];

        foreach ($translations->states() as $locale => $state) {
            $name = 'language_' . str_replace('-', '_', $locale);
            $language = self::languageName($locale) . ($locale === $translations->default() ? ' (default)' : '');
            $version = $translations->in($locale);

            if ($locale === $record->locale) {
                $actions[] = Action::make($name)->label($language)->color('primary')->outlined()->disabled();
            } elseif ($version !== null) {
                $suffix = $state === TranslationState::Outdated ? ' (outdated)' : '';
                $actions[] = Action::make($name)->label($language . $suffix)->color($state->color())->outlined()->url($editUrl($version));
            } else {
                $actions[] = Action::make($name)
                    ->label('Translate to ' . self::languageName($locale) . " ({$state->label()})")
                    ->icon(Heroicon::OutlinedLanguage)
                    ->color('gray')
                    ->outlined()
                    ->action(static function (Component $livewire) use ($record, $translations, $locale, $editUrl): void {
                        $translation = self::translate($translations->source() ?? $record, $locale);

                        if ($translation !== null) {
                            $livewire->redirect($editUrl($translation));
                        }
                    });
            }
        }

        return $actions;
    }

    /** `cs` → Czech, `de-at` → German (Austria); the code itself without the intl extension. */
    public static function languageName(string $locale): string
    {
        $name = class_exists(Locale::class) ? Locale::getDisplayName(str_replace('-', '_', $locale), 'en') : '';

        return is_string($name) && $name !== '' ? ucfirst($name) : $locale;
    }

    /** Creates the version of `$source` in `$locale`, unpublished; null (with a notification) when it is refused. */
    public static function translate(Page|SharedBlock $source, string $locale): Page|SharedBlock|null
    {
        $user = auth()->user();
        $author = $user instanceof User ? $user : null;

        try {
            if ($source instanceof SharedBlock) {
                $id = CommandBus::dispatch(new SaveSharedBlockCommand(null, [
                    'name' => $source->name,
                    'locale' => $locale,
                    'translation_key' => $source->translation_key,
                    'blocks' => $source->blocks ?? [],
                ], $author));

                return SharedBlock::query()->findOrFail($id);
            }

            $saved = CommandBus::dispatch(new SavePageCommand(null, self::pageTranslation($source, $locale), RevisionSource::Admin, $author));

            return Page::query()->findOrFail($saved->pageId);
        } catch (InvalidPageContent|InvalidSharedBlock $invalid) {
            Notification::make()->danger()->title('The translation could not be created')->body(implode("\n", $invalid->problems))->persistent()->send();

            return null;
        }
    }

    /**
     * The page in `$locale` on those of the source's sites that have the language, in the same place, not published. Its slug
     * is the source's, unless a page of that language on those sites has it.
     *
     * @return array<string, mixed>
     */
    private static function pageTranslation(Page $source, string $locale): array
    {
        $placements = [];

        foreach ($source->sites()->get() as $site) {
            if (SiteLocale::query()->where('site_id', $site->id)->where('locale', $locale)->exists()) {
                $placements[] = ['site_id' => $site->id, 'sort' => $site->placementSort(), 'in_menu' => $site->placementInMenu(), 'is_home' => false];
            }
        }

        $taken = Page::query()
            ->where('locale', $locale)
            ->where('slug', $source->slug)
            ->whereHas('sites', static fn ($sites) => $sites->whereIn('sites.id', array_column($placements, 'site_id')))
            ->exists();

        return [
            'title' => $source->title,
            'slug' => $taken ? "{$source->slug}-{$locale}" : $source->slug,
            'description' => $source->description,
            'noindex' => $source->noindex,
            'og_image' => $source->og_image,
            'blocks' => $source->blocks ?? [],
            'is_published' => false,
            'offer_in_other_locales' => $source->offer_in_other_locales,
            'locale' => $locale,
            'translation_key' => $source->translation_key,
            'sites' => $placements,
        ];
    }
}
