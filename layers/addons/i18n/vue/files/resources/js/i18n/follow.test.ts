// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';

import { readInitialLocale } from '@/i18n/follow';
import { findLocale, findLocaleByBrowser, readLocaleProp, supportedLocales } from '@/i18n/locales';

const first = supportedLocales[0];

function embedPage(props: unknown): void {
    const script = document.createElement('script');
    script.dataset.page = 'app';
    script.type = 'application/json';
    script.textContent = JSON.stringify({ component: 'Test', props });
    document.body.append(script);
}

describe('locale of the first page', () => {
    afterEach(() => {
        document.body.replaceChildren();
    });

    it('is read from the page Inertia embeds', () => {
        embedPage({
            locale: {
                catalog: first.catalog,
                browser: first.browser,
                default: first.catalog,
                supported: [],
                alternates: [{ hreflang: first.browser, url: 'https://example.com/' }],
            },
        });

        expect(readInitialLocale()?.catalog).toBe(first.catalog);
        expect(readInitialLocale()?.alternates).toEqual([{ hreflang: first.browser, url: 'https://example.com/' }]);
    });

    it('is null without a page, without the prop or with a locale the catalog does not have', () => {
        expect(readInitialLocale()).toBeNull();

        embedPage({});
        expect(readInitialLocale()).toBeNull();

        document.body.replaceChildren();
        embedPage({ locale: { catalog: 'xx_YY', browser: 'xx-YY', alternates: [] } });
        expect(readInitialLocale()).toBeNull();
    });
});

describe('locale forms', () => {
    it('map a BCP 47 tag and a catalog code to the same locale', () => {
        expect(findLocaleByBrowser(first.browser)).toBe(first.catalog);
        expect(findLocale(first.catalog)).toBe(first.catalog);
        expect(findLocaleByBrowser('xx-YY')).toBeUndefined();
        expect(findLocaleByBrowser(undefined)).toBeUndefined();
        expect(readLocaleProp('cs_CZ')).toBeNull();
    });
});
