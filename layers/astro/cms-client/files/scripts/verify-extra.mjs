// CMS checks run by scripts/verify-dist.mjs: the output is compared with the export the build was made from
// (node_modules/.astro/cms/source.json, written by src/lib/cms/client.ts).
import { existsSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

// Node runs the routes module of the pages as it is (type stripping), so the checks use the same paths as the build.
import { createRoutes } from '../src/lib/cms/routes.ts';

export default async function verifyCms({ dist, pages, fail, noindex, nonCanonical, sitemap, stagingGate, pageless }) {
    const cacheDir = resolve(process.cwd(), process.env.CMS_CACHE_DIR ?? 'node_modules/.astro/cms');
    const sourcePath = join(cacheDir, 'source.json');
    if (!existsSync(sourcePath)) return fail(`Missing ${sourcePath}: the build did not load the CMS export.`);

    const { source, export: data } = JSON.parse(readFileSync(sourcePath, 'utf8'));
    const routes = createRoutes(data);
    const trim = (path) => (path.length > 1 ? path.replace(/\/$/, '') : '/');
    const attr = (html, pattern) => html.match(pattern)?.[1] ?? null;

    // Every page of the export exists as HTML in its language, every language has its 404 page, and no page exists that the
    // export does not know. The styling-neutral base (`pageless`: no page route in the project, see verify-dist.mjs) renders no
    // page, so nothing of the export is expected there; the export, the media and the other checks below still run.
    const errorPages = new Map(routes.locales.map((code) => [trim(`${code === routes.defaultLocale ? '' : `/${code}`}/404`), code]));
    const expected = new Map(data.pages.map((page) => [trim(routes.pathOf(page)), page]));
    if (!pageless) for (const path of [...expected.keys(), ...errorPages.keys()]) if (!pages.has(path)) fail(`Missing page ${path} from the export.`);
    for (const path of pages.keys()) if (!expected.has(path) && !errorPages.has(path)) fail(`Page ${path} is not in the export.`);
    for (const [path, code] of errorPages) {
        const lang = pages.has(path) ? attr(pages.get(path), /<html[^>]*\slang="([^"]+)"/i) : code;
        if (lang !== code) fail(`${path}: <html lang="${lang}">, expected ${code}.`);
    }
    console.log(`verify-dist: source ${source}, site ${data.site.key}, ${routes.locales.join(', ')}, ${data.pages.length} pages from the export.`);

    for (const [path, page] of expected) {
        const html = pages.get(path);
        if (html === undefined) continue;

        // The language of the page is its route's; a page shown in place of a translation marks its content with the language
        // of that content and names the original as canonical.
        const lang = attr(html, /<html[^>]*\slang="([^"]+)"/i);
        if (lang !== page.locale) fail(`${path}: <html lang="${lang}">, expected ${page.locale}.`);
        const canonical = attr(html, /<link\s+rel="canonical"\s+href="([^"]+)"/i);
        if (page.fallback) {
            if (!canonical || new URL(canonical).pathname !== page.fallback.originalPath)
                fail(`${path}: shows the page ${page.fallback.originalPath} in place of a translation, so that is its canonical, not ${canonical}.`);
            if (!new RegExp(`<article[^>]*\\slang="${page.fallback.contentLocale}"`).test(html))
                fail(`${path}: the content shown from ${page.fallback.contentLocale} is not marked lang="${page.fallback.contentLocale}".`);
            if (!nonCanonical.has(path)) fail(`${path}: verify-dist does not see the page as non-canonical.`);
        }

        // hreflang: exactly the real translations of the page (routes.ts), as absolute URLs.
        const hreflang = [...html.matchAll(/<link\s+rel="alternate"\s+hreflang="([^"]+)"\s+href="([^"]+)"/gi)].map(
            (match) => `${match[1]} ${new URL(match[2]).pathname}`,
        );
        const wanted = routes.alternates(page).map((alternate) => `${alternate.hreflang} ${alternate.path}`);
        if (hreflang.join(',') !== wanted.join(',')) fail(`${path}: hreflang [${hreflang.join(', ')}], expected [${wanted.join(', ')}].`);

        // `noindex` of the export is the `noindex` of the HTML; the sitemap carries the `updatedAt` of the export as `lastmod`
        // (never the build time); a listed page has its Markdown version and advertises it, any other page has none.
        const expectedNoindex = (page.noindex ?? false) || stagingGate;
        if (expectedNoindex !== noindex.has(path)) fail(`${path}: noindex is ${expectedNoindex} in the export but ${noindex.has(path)} in the HTML.`);

        const markdownPath = routes.markdownPathOf(page);
        const advertised = /<link\s+rel="alternate"\s+type="text\/markdown"\s+href="([^"]+)"/i.test(html);
        if (markdownPath === null) {
            const own = join(dist, `${path === '/' ? '/index' : path}.md`);
            if (existsSync(own) || advertised) fail(`${path}: this page must have no Markdown version.`);
            continue;
        }
        if (!existsSync(join(dist, markdownPath))) fail(`${path}: Markdown version ${markdownPath} is missing.`);
        if (!advertised) fail(`${path}: missing <link rel="alternate" type="text/markdown">.`);

        if (sitemap.size > 0 && page.updatedAt) {
            const lastmod = sitemap.get(path);
            if (!lastmod || Date.parse(lastmod) !== Date.parse(page.updatedAt))
                fail(`${path}: sitemap lastmod ${lastmod} is not the page updatedAt ${page.updatedAt}.`);
        }
    }

    // Media: referenced files exist (fixture: in dist/_cms; backend: verified on the site by the build).
    const manifestPath = join(cacheDir, 'media-manifest.json');
    if (!existsSync(manifestPath)) return fail(`Missing media manifest ${manifestPath}.`);
    const media = JSON.parse(readFileSync(manifestPath, 'utf8'));
    const known = new Set(media.names);

    const referenced = new Set();
    for (const html of pages.values()) for (const match of html.matchAll(/\/_cms\/[a-f0-9]{20}\.[a-z0-9]+/g)) referenced.add(match[0]);
    for (const path of referenced) {
        const name = path.slice('/_cms/'.length);
        if (!known.has(name)) fail(`HTML references ${path}, which is not in the export.`);
        else if (media.bundled && !existsSync(join(dist, '_cms', name))) fail(`dist/_cms/${name} is missing.`);
    }
    if (!media.bundled && existsSync(join(dist, '_cms'))) fail('dist/_cms exists although the backend serves the media.');
    if (media.bundled) console.log(`verify-dist: ${media.names.length} media file(s) in dist/_cms.`);

    // No internal addresses (admin storage, export API) in the output.
    for (const [path, html] of pages)
        if (/\/cms-media\/|\/storage\//.test(html)) fail(`${path} links to the admin media storage; media must come from /_cms/.`);
}
