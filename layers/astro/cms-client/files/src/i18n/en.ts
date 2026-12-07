// Interface texts in English: everything on the site that is not content of the CMS. One typed file per language
// (framework/astro/content.md); a new language copies this one and is declared in locales.ts.
export const en = {
    /** The language's own name, in the language switcher. */
    languageName: 'English',
    skipToContent: 'Skip to content',
    menu: 'Menu',
    mainNavigation: 'Main',
    languages: 'Languages',
    /** Above a page shown in this language because it has no translation yet. */
    fallbackNotice: 'This page is not available in English yet.',
    notFoundTitle: 'Page not found',
    backHome: 'Back to the home page',
};

export type Dictionary = typeof en;
