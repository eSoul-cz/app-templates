import localesJson from '../../../lang/locales.json';
import { locales as catalogLocales } from './generated/catalog';

/** A locale in the catalog form (`ll_CC`): the locales of lang/locales.json, as the generated catalog types them. */
export type CatalogLocale = (typeof catalogLocales)[number];

/** One locale in its three spellings. Convert here and nowhere else: the catalog form for the catalog, BCP 47 for `<html lang>`, headers and `Intl`, the segment for URLs. */
export interface LocaleForms {
    catalog: CatalogLocale;
    browser: string;
    segment: string;
}

/** An alternate version of a page for `hreflang`, from the backend. */
export interface LocaleAlternate {
    hreflang: string;
    url: string;
}

/** The shared Inertia prop `locale` (App\Infrastructure\Localization\LocaleProps): the locale of the page and what a language switch needs. */
export interface LocaleProp extends LocaleForms {
    default: CatalogLocale;
    supported: LocaleForms[];
    alternates: LocaleAlternate[];
}

export const supportedLocales: readonly LocaleForms[] = catalogLocales.map((catalog) => ({
    catalog,
    browser: catalog.replace('_', '-'),
    segment: catalog.split('_')[0].toLowerCase(),
}));

const defaultForms = supportedLocales.find((locale) => locale.catalog === localesJson.default);

if (defaultForms === undefined) {
    throw new Error(
        `The default locale "${localesJson.default}" of lang/locales.json is not in the generated catalog; run php artisan texts:cache:compile.`,
    );
}

/** The locale a visitor gets without a choice. */
export const defaultLocale: CatalogLocale = defaultForms.catalog;

export function findLocale(catalog: unknown): CatalogLocale | undefined {
    return supportedLocales.find((locale) => locale.catalog === catalog)?.catalog;
}

/** The locale of a BCP 47 tag such as the `Content-Language` header carries. */
export function findLocaleByBrowser(tag: string | undefined): CatalogLocale | undefined {
    return supportedLocales.find((locale) => locale.browser === tag)?.catalog;
}

/** Reads the shared `locale` prop; null when it is missing or names a locale that is not in the catalog. */
export function readLocaleProp(value: unknown): LocaleProp | null {
    if (typeof value !== 'object' || value === null) {
        return null;
    }

    const prop = value as Partial<LocaleProp>;
    const catalog = findLocale(prop.catalog);

    if (catalog === undefined || typeof prop.browser !== 'string' || !Array.isArray(prop.alternates)) {
        return null;
    }

    return { ...(prop as LocaleProp), catalog };
}
