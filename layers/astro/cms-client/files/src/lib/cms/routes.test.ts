import { describe, expect, it } from 'vitest';

import { createRoutes, type RoutedPage } from './routes';

const page = (fields: Partial<RoutedPage> & Pick<RoutedPage, 'id' | 'locale' | 'slug'>): RoutedPage => ({
    translationKey: `key-${fields.id}`,
    isHome: false,
    inMenu: true,
    sort: fields.id * 10,
    title: fields.slug,
    noindex: false,
    fallback: null,
    ...fields,
});

// English is the default language; Czech translates the home and "about", shows "thanks" from English and has no "terms".
const home = page({ id: 1, locale: 'en', slug: 'home', isHome: true, translationKey: 'home' });
const about = page({ id: 2, locale: 'en', slug: 'about', translationKey: 'about' });
const thanks = page({ id: 3, locale: 'en', slug: 'thanks', translationKey: 'thanks', inMenu: false, noindex: true });
const terms = page({ id: 4, locale: 'en', slug: 'terms', translationKey: 'terms', sort: 5 });
const uvod = page({ id: 6, locale: 'cs', slug: 'uvod', isHome: true, translationKey: 'home' });
const oNas = page({ id: 7, locale: 'cs', slug: 'o-nas', translationKey: 'about' });
const thanksInCzech = page({ ...thanks, locale: 'cs', fallback: { contentLocale: 'en', originalPath: '/thanks/' } });
const aboutFallback = page({ ...about, locale: 'cs', slug: 'about', fallback: { contentLocale: 'en', originalPath: '/about/' } });

const routes = createRoutes({
    locales: [
        { code: 'en', default: true },
        { code: 'cs', default: false },
    ],
    pages: [home, about, thanks, terms, uvod, oNas, thanksInCzech],
});

describe('routes of the export', () => {
    it('puts the default language at the root and every other language under its code', () => {
        expect([home, about, uvod, oNas, thanksInCzech].map((entry) => routes.pathOf(entry))).toEqual([
            '/',
            '/about/',
            '/cs/',
            '/cs/o-nas/',
            '/cs/thanks/',
        ]);
        expect([home, about, uvod, oNas].map((entry) => routes.param(entry))).toEqual([undefined, 'about', 'cs', 'cs/o-nas']);
        expect(routes.pageAt('/cs/o-nas/')).toBe(oNas);
    });

    it('gives a Markdown version only to real, indexable pages', () => {
        expect([home, about, uvod, oNas, thanks, thanksInCzech].map((entry) => routes.markdownPathOf(entry))).toEqual([
            '/index.md',
            '/about.md',
            '/cs/index.md',
            '/cs/o-nas.md',
            null,
            null,
        ]);
    });

    it('lists real translations as hreflang alternates, with x-default for the default language', () => {
        const expected = [
            { hreflang: 'en', path: '/about/' },
            { hreflang: 'cs', path: '/cs/o-nas/' },
            { hreflang: 'x-default', path: '/about/' },
        ];
        expect(routes.alternates(about)).toEqual(expected);
        expect(routes.alternates(oNas)).toEqual(expected);
        expect(routes.alternates(terms)).toEqual([]);
    });

    it('keeps a page shown in place of a translation out of every hreflang set', () => {
        const withFallback = createRoutes({
            locales: [
                { code: 'en', default: true },
                { code: 'cs', default: false },
            ],
            pages: [home, about, uvod, aboutFallback],
        });
        expect(withFallback.alternates(about)).toEqual([]);
        expect(withFallback.alternates(aboutFallback)).toEqual([]);
    });

    it('switches to the same page in every language, its fallback, or else that language home page', () => {
        expect(routes.languages(about)).toEqual([
            { locale: 'en', path: '/about/', current: true, fallback: false },
            { locale: 'cs', path: '/cs/o-nas/', current: false, fallback: false },
        ]);
        expect(routes.languages(thanks)[1]).toEqual({ locale: 'cs', path: '/cs/thanks/', current: false, fallback: true });
        expect(routes.languages(terms)[1]).toEqual({ locale: 'cs', path: '/cs/', current: false, fallback: false });
    });

    it('builds the menu of a language from its pages with inMenu, in the order of the CMS', () => {
        expect(routes.menu('en')).toEqual([
            { href: '/terms/', label: 'terms' },
            { href: '/', label: 'home' },
            { href: '/about/', label: 'about' },
        ]);
        expect(routes.menu('cs').map((link) => link.href)).toEqual(['/cs/', '/cs/o-nas/']);
    });
});
