// Sitemap data from the export the build was made from (node_modules/.astro/cms/source.json, written by client.ts).
// @astrojs/sitemap runs after the content was loaded, but in another module graph than the loaders, so the export
// is read from that file instead of being shared in memory. The routes are those of the pages (routes.ts).
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

import type { SitemapItem } from '@astrojs/sitemap';
import { cmsEnv } from './env';
import { createRoutes, type Routes } from './routes';
import type { CmsExport, CmsPage } from './schema';

let routes: Routes<CmsPage> | undefined;

function load(): Routes<CmsPage> {
    if (routes) return routes;

    const file = join(cmsEnv.cacheDir, 'source.json');
    if (!existsSync(file)) throw new Error(`Sitemap: ${file} is missing, the build did not load the CMS export.`);

    const { export: data } = JSON.parse(readFileSync(file, 'utf8')) as { export: CmsExport };
    routes = createRoutes(data);
    return routes;
}

const pageOf = (url: string) => load().pageAt(new URL(url).pathname);

/**
 * Only real, indexable pages are in the sitemap: a `noindex` page and a page shown in place of a missing translation (its
 * canonical is the original) are not. Error pages and anything else the export does not know stay out too.
 */
export const sitemapFilter = (url: string): boolean => {
    const page = pageOf(url);
    return page !== undefined && load().isListed(page);
};

/**
 * `lastmod` is the date the page content last changed (`updatedAt` of the export), never the build time. A page with
 * translations lists them as `xhtml:link` alternates, the same set as its `hreflang` links (routes.ts); the `i18n` option of
 * the integration cannot do this, because it pairs pages by path and translations have slugs of their own.
 */
export const sitemapSerialize = (item: SitemapItem): SitemapItem => {
    const page = pageOf(item.url);
    if (!page) return item;
    const origin = new URL(item.url).origin;
    const links = load()
        .alternates(page)
        .map((alternate) => ({ lang: alternate.hreflang, url: new URL(alternate.path, origin).href }));
    return { ...item, lastmod: page.updatedAt, ...(links.length > 0 ? { links } : {}) };
};
