// The site as the pages see it: the routes of the export (routes.ts), the languages with their settings and interface texts,
// and the site itself, from the content collections (Astro caches them).
import { createHash } from 'node:crypto';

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
    /**
     * The cache key of a page for incremental builds (ADR-0010, Decision 10; `PUBLISHER_INCREMENTAL=1`): the digest of its
     * export entry and a hash of everything else it renders: the site, its language's settings and menu, its language links,
     * `hreflang`, Markdown link and the build's origin and staging gate. A page whose key and code are unchanged is copied
     * from the previous build; a wrong key would ship a stale page, so the publisher compares with a forced build.
     */
    pageKey(page: CmsPage): string;
    /** The cache key of a page's Markdown version: its entry and the origin of its absolute image URLs. */
    markdownKey(page: CmsPage): string;
}

const hash = (value: unknown) => createHash('sha256').update(JSON.stringify(value)).digest('hex').slice(0, 32);

export async function loadSite(): Promise<Site> {
    const entries = await getCollection('pages');
    const pages = entries.map((entry) => entry.data);
    const digests = new Map(entries.map((entry) => [entry.data, entry.digest ?? hash(entry.data)]));
    const environment = [import.meta.env.SITE, import.meta.env.PUBLIC_NOINDEX];
    const locales = (await getCollection('locales')).map((entry) => entry.data).sort((a, b) => a.position - b.position);
    const site = (await getEntry('site', 'site'))!.data;
    const languages = new Map(
        locales.map((locale) => [locale.code, { code: locale.code, settings: locale.settings, texts: dictionary(locale.code) }]),
    );

    const routes = createRoutes({ locales, pages });
    return {
        site,
        routes,
        language(code) {
            const found = languages.get(code);
            if (!found) throw new Error(`The export has no language ${code}.`);
            return found;
        },
        pageKey(page) {
            const frame = [
                site,
                languages.get(page.locale)?.settings,
                routes.menu(page.locale),
                routes.languages(page),
                routes.alternates(page),
                routes.markdownPathOf(page),
                environment,
            ];
            return `${digests.get(page)}-${hash(frame)}`;
        },
        markdownKey: (page) => `${digests.get(page)}-${hash(environment)}`,
    };
}
