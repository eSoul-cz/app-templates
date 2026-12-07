<?php

declare(strict_types=1);

namespace App\Infrastructure\Filament\Translations;

use App\Infrastructure\Filament\CmsAdmin;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\SharedBlock;
use App\Infrastructure\Models\SiteLocale;
use Illuminate\Support\Collection;

/**
 * The versions of a page or shared block in the languages of its sites in view (ADR-0012 Decision 5): the versions share a
 * translation key, the default language's version is the source of the others. A page's languages are those of its sites, a
 * shared block's those of every site; the default is the first site's default language.
 */
final readonly class Translations
{
    /**
     * @param  list<string>  $locales  the default first
     * @param  Collection<string, Page|SharedBlock>  $versions  by language
     */
    private function __construct(public array $locales, private Collection $versions) {}

    public static function of(Page|SharedBlock $record): self
    {
        $sites = CmsAdmin::sites()->modelKeys();
        $siteIds = $record instanceof Page ? array_values(array_intersect($record->siteIds(), $sites)) : $sites;
        $locales = SiteLocale::query()->whereIn('site_id', $siteIds)->orderBy('position')->orderBy('site_id')->pluck('locale')->all();
        // A deleted shared block variant is restored by saving it again (so it counts as missing); a deleted page's version
        // still holds its language, so it is shown as deleted.
        /** @var Collection<int, Page|SharedBlock> $versions */
        $versions = $record instanceof Page
            ? Page::withTrashed()->where('translation_key', $record->translation_key)->get()
            : SharedBlock::query()->where('translation_key', $record->translation_key)->get();

        /** @var Collection<string, Page|SharedBlock> $byLocale */
        $byLocale = $versions->keyBy(static fn (Page|SharedBlock $version): string => $version->locale);

        return new self(array_values(array_unique([...array_filter($locales, is_string(...)), $record->locale])), $byLocale);
    }

    public function default(): string
    {
        return $this->locales[0];
    }

    /** The default language's version, which the others translate. */
    public function source(): Page|SharedBlock|null
    {
        $source = $this->versions->get($this->default());

        return $source?->trashed() === true ? null : $source;
    }

    public function in(string $locale): Page|SharedBlock|null
    {
        return $this->versions->get($locale);
    }

    /** Whether the record translates a source of the default language. */
    public function translates(Page|SharedBlock $record): bool
    {
        return $record->locale !== $this->default() && $this->source() !== null;
    }

    public function state(string $locale): TranslationState
    {
        $version = $this->in($locale);
        $source = $this->source();

        if ($version !== null) {
            if ($version->trashed()) {
                return TranslationState::Deleted;
            }

            // The site falls back to the default language while a translation is not published.
            if ($version instanceof Page && ! $version->is_published && $locale !== $this->default()) {
                return TranslationState::Draft;
            }

            $outdated = $locale !== $this->default() && $source?->updated_at !== null && $version->updated_at !== null && $source->updated_at->greaterThan($version->updated_at);

            return $outdated ? TranslationState::Outdated : TranslationState::Translated;
        }

        if ($source === null) {
            return TranslationState::Missing;
        }

        // A shared block always falls back; a page only when it is offered in the other languages.
        return $source instanceof Page && ! $source->offer_in_other_locales ? TranslationState::NotOffered : TranslationState::FallsBack;
    }

    /** @return array<string, TranslationState> by language, the default first */
    public function states(): array
    {
        $states = [];

        foreach ($this->locales as $locale) {
            $states[$locale] = $this->state($locale);
        }

        return $states;
    }
}
