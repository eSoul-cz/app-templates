// The site as the pages see it: the routes of the export (routes.ts), the languages with their settings and interface texts,
// and the site itself, from the content collections (Astro caches them).
import { getCollection, getEntry } from 'astro:content';

import { dictionary, type Dictionary } from '../../i18n/locales';
import { createRoutes, type Routes } from './routes';
import type { CmsPage, CmsSettings, CmsSite } from './schema';

export interface SiteLanguage {
    code: string;
    settings: CmsSettings;
    texts: Dictionary;
}

export interface Site {
    site: CmsSite;
    routes: Routes<CmsPage>;
    language(code: string): SiteLanguage;
}

export async function loadSite(): Promise<Site> {
    const pages = (await getCollection('pages')).map((entry) => entry.data);
    const locales = (await getCollection('locales')).map((entry) => entry.data).sort((a, b) => a.position - b.position);
    const site = (await getEntry('site', 'site'))!.data;
    const languages = new Map(
        locales.map((locale) => [locale.code, { code: locale.code, settings: locale.settings, texts: dictionary(locale.code) }]),
    );

    return {
        site,
        routes: createRoutes({ locales, pages }),
        language(code) {
            const found = languages.get(code);
            if (!found) throw new Error(`The export has no language ${code}.`);
            return found;
        },
    };
}
