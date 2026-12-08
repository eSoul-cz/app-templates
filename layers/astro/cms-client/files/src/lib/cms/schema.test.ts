import { describe, expect, it } from 'vitest';

import fixture from './fixture.json';
import { exportSchema } from './schema';

// The fixture is the golden export: English is the default language, Czech the other one.
const withSlug = (slug: string, which: (page: { slug: string; isHome: boolean; locale: string }) => boolean) => {
    const data = structuredClone(fixture);
    const page = data.pages.find(which);
    if (!page) throw new Error('No such page in the fixture.');
    page.slug = slug;
    return data;
};

const issues = (data: unknown) => {
    const result = exportSchema.safeParse(data);
    return result.success ? [] : result.error.issues.map((issue) => issue.message);
};

const englishHome = (page: { isHome: boolean; locale: string }) => page.isHome && page.locale === 'en';
const englishAbout = (page: { slug: string; locale: string }) => page.slug === 'about' && page.locale === 'en';
const czechAbout = (page: { slug: string; locale: string }) => page.slug === 'o-nas' && page.locale === 'cs';

describe('the export', () => {
    it('accepts the golden export', () => {
        expect(issues(fixture)).toEqual([]);
    });

    it('lets the home page take any slug, since it is rendered at the root of its language', () => {
        for (const slug of ['cs', '404', 'index']) expect(issues(withSlug(slug, englishHome))).toEqual([]);
    });

    it('rejects a page of the default language whose slug is the prefix of another language', () => {
        expect(issues(withSlug('cs', englishAbout))).toEqual(['Slug cs is the code of a language of the site.']);
    });

    it('rejects a page whose Markdown version would be the home page’s index.md', () => {
        expect(issues(withSlug('index', englishAbout))).toEqual(['Slug index is the Markdown version of the home page of en.']);
        expect(issues(withSlug('index', czechAbout))).toEqual(['Slug index is the Markdown version of the home page of cs.']);
    });
});
