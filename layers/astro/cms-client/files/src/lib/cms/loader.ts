import type { Loader } from 'astro/loaders';
import { loadExport } from './client';

type Part = 'pages' | 'locales' | 'site';

/** Content layer loader over the export. The collections share one load. */
export function cmsLoader(part: Part): Loader {
    return {
        name: `cms-${part}`,
        async load({ store, parseData, generateDigest, logger }) {
            const data = await loadExport(logger);

            // A page's id is unique per language; a language keeps its position, so the default and the CMS's order survive.
            const entries: [string, Record<string, unknown>][] =
                part === 'pages'
                    ? data.pages.map((page) => [`${page.locale}/${page.slug}`, page])
                    : part === 'locales'
                      ? data.locales.map((locale, position) => [locale.code, { ...locale, position }])
                      : [['site', data.site]];

            // The data store survives between builds: without clear() deleted pages would stay in it.
            store.clear();
            for (const [id, item] of entries) {
                const parsed = await parseData({ id, data: item });
                store.set({ id, data: parsed, digest: generateDigest(parsed) });
            }
        },
    };
}
