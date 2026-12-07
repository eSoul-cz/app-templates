import type { APIRoute } from 'astro';

import { loadSite } from '../lib/cms/site';
import { buildLlmsTxt } from '../lib/seo/llms';

// /llms.txt: the real, indexable pages of the export (src/lib/cms/routes.ts), grouped by language on a site with several, in
// the order of the site. A `noindex` page and a page shown in place of a translation are not listed. With the staging gate
// (PUBLIC_NOINDEX=true) the file stays reachable but lists nothing.
export const GET: APIRoute = async ({ site }) => {
    const noindex = import.meta.env.PUBLIC_NOINDEX === 'true';
    const { routes, language } = await loadSite();
    const { settings } = language(routes.defaultLocale);
    const origin = site ?? new URL('http://localhost:4321');
    const grouped = routes.locales.length > 1;

    const pages = routes.locales.flatMap((code) => {
        const { settings: local, texts } = language(code);
        return routes.pages
            .filter((page) => page.locale === code && routes.isListed(page))
            .sort((a, b) => a.sort - b.sort || a.id - b.id)
            .map((page) => ({
                url: new URL(routes.pathOf(page), origin).href,
                title: page.title,
                description: page.description ?? local.description,
                section: grouped ? texts.languageName : undefined,
            }));
    });

    const body = buildLlmsTxt({ siteName: settings.siteName, description: noindex ? null : settings.description, pages: noindex ? [] : pages });
    return new Response(body, { headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
};
