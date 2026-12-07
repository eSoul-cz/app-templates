// The routes of the site, from the export: the one place that turns a page into its URL and a translation key into the
// page's translations (ADR-0012 of esoul-infrastructure; framework/astro/content.md). Links, the menu, the language switcher,
// `hreflang`, the canonical URL, the Markdown versions, the sitemap and llms.txt all come from here.
//
// The default language lives at the root (`/`, `/<slug>/`), every other language under its code (`/en/`, `/en/<slug>/`).
// A page with `fallback` is the default language's page shown in another language: it has a URL in that language, but its
// canonical is the original, it has no Markdown version, no `hreflang` and is not listed in the sitemap or llms.txt.
import type { CmsPage, CmsSiteLocale } from './schema';

/** What the routes need of a page. */
export type RoutedPage = Pick<CmsPage, 'id' | 'locale' | 'translationKey' | 'slug' | 'isHome' | 'inMenu' | 'sort' | 'title' | 'noindex' | 'fallback'>;

export interface Alternate {
    hreflang: string;
    path: string;
}

export interface LanguageLink {
    locale: string;
    path: string;
    current: boolean;
    /** The page exists in this language only as the default language's page. */
    fallback: boolean;
}

export interface MenuLink {
    href: string;
    label: string;
}

export interface Routes<Page extends RoutedPage = CmsPage> {
    defaultLocale: string;
    /** The site's language codes, the default first as the CMS orders them. */
    locales: string[];
    pages: Page[];
    homePath(locale: string): string;
    pathOf(page: Page): string;
    /** Real, indexable pages: the ones with a Markdown version, in the sitemap and in llms.txt. */
    isListed(page: Page): boolean;
    /** The parameter of `[...slug]`: the path without its slashes (`undefined` for `/`). */
    param(page: Page): string | undefined;
    /** `/index.md`, `/<slug>.md`, `/<code>/index.md`, `/<code>/<slug>.md`; `null` for a page that has none. */
    markdownPathOf(page: Page): string | null;
    /**
     * `hreflang` of a page: itself and its real translations, and `x-default` for the default language's version. Only a
     * listed page with at least one listed translation has them; a page shown in place of a translation is in no set.
     */
    alternates(page: Page): Alternate[];
    /** The language switcher: the same page in every language (its translation or its fallback), else that language's home. */
    languages(page: Page): LanguageLink[];
    /** The header of a language: its pages with `inMenu`, in the order of the CMS. */
    menu(locale: string): MenuLink[];
    /** The page at a site-relative path (`/about/`, `/cs/o-nas/`). */
    pageAt(path: string): Page | undefined;
}

export function createRoutes<Page extends RoutedPage>(data: { locales: Pick<CmsSiteLocale, 'code' | 'default'>[]; pages: Page[] }): Routes<Page> {
    const defaultLocale = data.locales.find((locale) => locale.default)?.code ?? data.locales[0].code;
    const order = data.locales.map((locale) => locale.code);
    const bySort = (a: Page, b: Page) => a.sort - b.sort || a.id - b.id;

    const prefix = (locale: string) => (locale === defaultLocale ? '' : `/${locale}`);
    const homePath = (locale: string) => `${prefix(locale)}/`;
    const pathOf = (page: Page) => (page.isHome ? homePath(page.locale) : `${prefix(page.locale)}/${page.slug}/`);
    const isListed = (page: Page) => page.fallback === null && !page.noindex;

    const translations = new Map<string, Page[]>();
    for (const page of data.pages) translations.set(page.translationKey, [...(translations.get(page.translationKey) ?? []), page]);
    const sibling = (page: Page, locale: string) => translations.get(page.translationKey)?.find((candidate) => candidate.locale === locale);

    return {
        defaultLocale,
        locales: order,
        pages: data.pages,
        homePath,
        pathOf,
        isListed,

        param: (page: Page) => pathOf(page).replace(/^\/|\/$/g, '') || undefined,

        markdownPathOf: (page: Page) => (isListed(page) ? `${prefix(page.locale)}/${page.isHome ? 'index' : page.slug}.md` : null),

        alternates(page: Page): Alternate[] {
            if (!isListed(page)) return [];
            const real = (translations.get(page.translationKey) ?? [])
                .filter(isListed)
                .sort((a, b) => order.indexOf(a.locale) - order.indexOf(b.locale));
            if (real.length < 2) return [];
            const alternates = real.map((translation) => ({ hreflang: translation.locale, path: pathOf(translation) }));
            const original = real.find((translation) => translation.locale === defaultLocale);
            return original ? [...alternates, { hreflang: 'x-default', path: pathOf(original) }] : alternates;
        },

        languages: (page: Page): LanguageLink[] =>
            order.map((locale) => {
                const target = sibling(page, locale);
                return {
                    locale,
                    path: target ? pathOf(target) : homePath(locale),
                    current: locale === page.locale,
                    fallback: target?.fallback != null,
                };
            }),

        menu: (locale: string): MenuLink[] =>
            data.pages
                .filter((page) => page.locale === locale && page.inMenu)
                .sort(bySort)
                .map((page) => ({ href: pathOf(page), label: page.title })),

        pageAt: (path: string) => data.pages.find((page) => pathOf(page) === path),
    };
}
