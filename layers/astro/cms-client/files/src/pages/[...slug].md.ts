import type { APIRoute, GetStaticPaths } from 'astro';

import { pageToMarkdown } from '../lib/cms/markdown';
import type { CmsPage } from '../lib/cms/schema';
import { loadSite } from '../lib/cms/site';

// Markdown versions of the real, indexable pages (src/lib/cms/routes.ts): /index.md and /<slug>.md in the default language,
// /<code>/index.md and /<code>/<slug>.md in the others. A `noindex` page and a page shown in place of a translation have none.
export const getStaticPaths = (async () => {
    const { routes, markdownKey } = await loadSite();
    return routes.pages.flatMap((page) => {
        const path = routes.markdownPathOf(page);
        return path ? [{ params: { slug: path.slice(1, -'.md'.length) }, props: { page }, cacheKey: markdownKey(page) }] : [];
    });
}) satisfies GetStaticPaths;

export const GET: APIRoute = ({ props, site }) => {
    const body = pageToMarkdown((props as { page: CmsPage }).page, site ?? new URL('http://localhost:4321'));
    return new Response(body, { headers: { 'Content-Type': 'text/markdown; charset=utf-8' } });
};
