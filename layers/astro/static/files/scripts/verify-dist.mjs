#!/usr/bin/env node
// Build verification before deploy (CI runs it after `pnpm build`; locally `pnpm verify`).
//
// Astro and the sitemap integration only log many of their errors and the build still finishes, so the output is
// checked here and the script exits 1 on any problem:
//   - every page has <title>, canonical, a Content-Security-Policy without 'unsafe-inline' / 'unsafe-eval' scripts,
//   - error pages (404.html, and <prefix>/404.html of a site in several languages) and pages whose canonical is another page
//     (a page shown in place of a missing translation) are left out of the sitemap and llms.txt,
//   - no admin / localhost addresses leak into the HTML, no `TODO` placeholders in visible text,
//   - robots.txt exists; with PUBLIC_NOINDEX=true it disallows everything, every page is noindex and there is no
//     sitemap; otherwise the sitemap lists exactly the indexable pages (no noindex page) and every entry has `lastmod`,
//   - llms.txt exists and, outside the staging gate, lists every indexable page and no noindex page.
//   - a build without any page is the styling-neutral base (see `pageless` below): then only robots.txt and llms.txt are checked.
//
// Layers may add checks: an optional `scripts/verify-extra.mjs` default-exports
// `async ({ dist, pages, fail, noindex, nonCanonical, sitemap, stagingGate, pageless })`
// (`sitemap` maps the path of every sitemap entry to its `lastmod`; `stagingGate` is PUBLIC_NOINDEX=true; `pageless` is true for the
// styling-neutral base: no page expected, nothing to compare with).
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const root = process.cwd();
const dist = resolve(root, process.argv[2] ?? 'dist');
const stagingGate = (process.env.PUBLIC_NOINDEX ?? readDotEnv().PUBLIC_NOINDEX) === 'true';
const problems = [];
const fail = (message) => problems.push(message);
const trim = (path) => (path.length > 1 ? path.replace(/\/$/, '') : '/');

function readDotEnv() {
    const path = join(root, '.env');
    if (!existsSync(path)) return {};
    return Object.fromEntries(
        readFileSync(path, 'utf8')
            .split(/\r?\n/)
            .map((line) => line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/))
            .filter(Boolean)
            .map((match) => [match[1], match[2].replace(/^(['"])(.*)\1$/, '$2')]),
    );
}

if (!existsSync(dist)) {
    console.error(`verify-dist: ${dist} does not exist.`);
    process.exit(1);
}

const htmlFiles = readdirSync(dist, { withFileTypes: true, recursive: true })
    .filter((entry) => entry.isFile() && entry.name.endsWith('.html'))
    .map((entry) => join(entry.parentPath, entry.name));

const pathOf = (file) =>
    trim(
        `/${relative(dist, file)}`
            .replace(/\\/g, '/')
            .replace(/index\.html$/, '')
            .replace(/\.html$/, ''),
    );

const pages = new Map(htmlFiles.map((file) => [pathOf(file), readFileSync(file, 'utf8')]));
const attr = (html, pattern) => html.match(pattern)?.[1] ?? null;

// The styling-neutral base (`bin/templates build --no-default-addons`) has no layout and no page of its own: the styling addons
// bring them (ADR-0005: an addon only adds files, so the base cannot ship a page that an addon replaces). Such a build has no HTML,
// and the sitemap integration writes no sitemap for it. It is "pageless" when the build has no HTML page AND the project has no page
// source (`.astro`, `.md`, `.mdx`, `.html` below src/pages; endpoints such as robots.txt.ts are no pages): nothing is expected but
// robots.txt and llms.txt. A project that has page sources (every build with a styling addon) is verified in full, so a page whose
// build is missing, the home page and the 404 page above all, still fails there.
const pagesDir = join(root, 'src/pages');
const pageSources = existsSync(pagesDir)
    ? readdirSync(pagesDir, { recursive: true }).filter((file) => /\.(astro|md|mdx|html)$/.test(String(file)))
    : [];
const pageless = pages.size === 0 && pageSources.length === 0;
if (pageless) {
    console.warn('verify-dist: no page in src/pages and none built: the styling-neutral base, home page, 404 page and sitemap are not expected.');
} else {
    if (!pages.has('/')) fail('Missing the home page (index.html).');
    if (!pages.has('/404')) fail('Missing 404.html.');
}

/** 404.html, and <prefix>/404.html of a site in several languages. */
const isErrorPage = (path) => path === '/404' || path.endsWith('/404');

// --- head -------------------------------------------------------------------------------
const noindex = new Set();
/** Pages whose canonical link names another page: neither the sitemap nor llms.txt lists them. */
const nonCanonical = new Set();
for (const [path, html] of pages) {
    if (attr(html, /<meta\s+name="robots"\s+content="([^"]*)"/i)?.includes('noindex')) noindex.add(path);
    if (!/<title>[^<]+<\/title>/.test(html)) fail(`${path}: missing <title>.`);
    const canonical = attr(html, /<link\s+rel="canonical"\s+href="([^"]+)"/i);
    if (!canonical) fail(`${path}: missing canonical.`);
    else if (!isErrorPage(path) && trim(new URL(canonical).pathname) !== path) nonCanonical.add(path);

    const csp = attr(html, /<meta\s+http-equiv="content-security-policy"\s+content="([^"]+)"/i);
    if (!csp) {
        fail(`${path}: missing Content-Security-Policy.`);
    } else {
        const scriptSrc = csp.split(';').find((directive) => directive.trim().startsWith('script-src ')) ?? '';
        if (/'unsafe-(inline|eval)'/.test(scriptSrc)) fail(`${path}: CSP script-src allows ${scriptSrc.match(/'unsafe-(inline|eval)'/)[0]}.`);
    }
}

// --- leaks and placeholders ---------------------------------------------------------------
// The configured site origin may be localhost (local and fixture builds); any other localhost URL is a leak.
const siteOrigin = new URL(process.env.SITE_URL ?? readDotEnv().SITE_URL ?? 'http://localhost:4321').origin;
if (/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(siteOrigin) && !process.env.SITE_URL && !readDotEnv().SITE_URL) {
    console.warn('verify-dist: SITE_URL is not set, canonical links point at localhost (fine for local and fixture builds, never for a deploy).');
}
for (const [path, html] of pages) {
    const leak = html.replaceAll(siteOrigin, '').match(/https?:\/\/(?:127\.0\.0\.1|localhost)(?::\d+)?\/|\/cms-api\/|href="[^"]*\/admin[/"]/);
    if (leak) fail(`${path}: contains an internal address (${leak[0]}).`);

    const markup = html.replace(/<(script|style)[\s\S]*?<\/\1>/g, '');
    const text = markup
        .replace(/<[^>]+>/g, ' ')
        .replace(/&nbsp;/g, ' ')
        .replace(/&amp;/g, '&')
        .replace(/\s+/g, ' ');
    if (/\sdata-todo(=|\s|>)/.test(markup)) fail(`${path}: element with data-todo.`);
    for (const match of text.matchAll(/\bTODO\b[^.]{0,40}/g)) fail(`${path}: placeholder "${match[0].trim()}".`);
}

// --- robots and sitemap -------------------------------------------------------------------
const robotsPath = join(dist, 'robots.txt');
if (!existsSync(robotsPath)) {
    fail('Missing robots.txt.');
} else {
    const robots = readFileSync(robotsPath, 'utf8');
    const disallowsAll = /^Disallow:\s*\/\s*$/m.test(robots);
    if (stagingGate && !disallowsAll) fail('PUBLIC_NOINDEX=true but robots.txt does not "Disallow: /".');
    if (!stagingGate && disallowsAll) fail('robots.txt disallows everything but PUBLIC_NOINDEX is not set.');
}

const sitemap = new Map();
if (stagingGate) {
    for (const path of pages.keys()) if (!noindex.has(path)) fail(`${path}: PUBLIC_NOINDEX=true but the page is indexable.`);
    if (existsSync(join(dist, 'sitemap-index.xml'))) fail('PUBLIC_NOINDEX=true but sitemap-index.xml exists.');
} else if (pageless) {
    // No page, no sitemap (the integration writes none).
} else if (!existsSync(join(dist, 'sitemap-index.xml'))) {
    fail('Missing sitemap-index.xml (the sitemap integration only logs its errors).');
} else {
    const entries = readdirSync(dist)
        .filter((name) => /^sitemap-\d+\.xml$/.test(name))
        .flatMap((name) => [...readFileSync(join(dist, name), 'utf8').matchAll(/<url>([\s\S]*?)<\/url>/g)].map((match) => match[1]));
    for (const entry of entries) {
        const loc = entry.match(/<loc>([^<]+)<\/loc>/)?.[1];
        if (loc) sitemap.set(trim(new URL(loc).pathname), entry.match(/<lastmod>([^<]+)<\/lastmod>/)?.[1] ?? null);
    }
    for (const [path, lastmod] of sitemap) {
        if (lastmod === null || Number.isNaN(Date.parse(lastmod))) fail(`sitemap entry without a valid lastmod: ${path}`);
        if (noindex.has(path)) fail(`noindex page in the sitemap: ${path}`);
        else if (nonCanonical.has(path)) fail(`page with another canonical in the sitemap: ${path}`);
        else if (!pages.has(path)) fail(`sitemap lists a page that the build does not produce: ${path}`);
    }
    for (const path of pages.keys())
        if (!isErrorPage(path) && !noindex.has(path) && !nonCanonical.has(path) && !sitemap.has(path))
            fail(`indexable page missing from the sitemap: ${path}`);
    console.log(`verify-dist: sitemap ${sitemap.size} URLs, noindex ${noindex.size} pages.`);
}

const llmsPath = join(dist, 'llms.txt');
if (!existsSync(llmsPath)) {
    fail('Missing llms.txt.');
} else {
    const llms = readFileSync(llmsPath, 'utf8');
    if (!/^# .+/m.test(llms)) fail('llms.txt has no title line ("# <site name>").');
    const listed = new Set([...llms.matchAll(/\]\(([^)\s]+)\)/g)].map((match) => trim(new URL(match[1], siteOrigin).pathname)));
    for (const path of listed) if (noindex.has(path)) fail(`noindex page in llms.txt: ${path}`);
    for (const path of listed) if (nonCanonical.has(path)) fail(`page with another canonical in llms.txt: ${path}`);
    if (stagingGate) {
        if (listed.size > 0) fail('PUBLIC_NOINDEX=true but llms.txt lists pages.');
    } else {
        for (const path of pages.keys())
            if (!isErrorPage(path) && !noindex.has(path) && !nonCanonical.has(path) && !listed.has(path))
                fail(`indexable page missing from llms.txt: ${path}`);
    }
}

// --- layer extensions ---------------------------------------------------------------------
const extra = join(root, 'scripts/verify-extra.mjs');
if (existsSync(extra)) {
    const { default: run } = await import(pathToFileURL(extra).href);
    await run({ dist, pages, fail, noindex, nonCanonical, sitemap, stagingGate, pageless });
}

if (problems.length > 0) {
    console.error(`\nverify-dist: ${problems.length} problem(s):\n${problems.map((problem) => `  - ${problem}`).join('\n')}`);
    process.exit(1);
}

console.log(`verify-dist: OK (${pages.size} HTML pages).`);
