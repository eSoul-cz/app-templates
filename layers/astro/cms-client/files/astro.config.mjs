// @ts-check
import { defineConfig, fontProviders } from 'astro/config';
import sitemap from '@astrojs/sitemap';
import vue from '@astrojs/vue';
import tailwindcss from '@tailwindcss/vite';

import cms from './src/lib/cms/integration';
import { readEnv as env } from './src/lib/cms/env';
import { sitemapFilter, sitemapSerialize } from './src/lib/cms/sitemap';
// @esoul-slot astro-imports

// Process env wins over `.env`, so Jenkins / Docker build args need no file.
const site = env('SITE_URL') || 'http://localhost:4321';
const noindex = env('PUBLIC_NOINDEX') === 'true';
// Dev server: /_cms/ media of the live export comes from the backend (fixture media is served by the integration).
const backend = env('DEV_BACKEND_URL') || 'http://127.0.0.1:8000';

// https://astro.build/config
export default defineConfig({
    site,
    // Incremental builds of the publisher (ADR-0010, Decision 10), per site with PUBLISHER_INCREMENTAL=1: a page whose cache key
    // (src/lib/cms/site.ts) and code are unchanged is copied from the previous build. Experimental in Astro, so off by default;
    // the publisher forces a full build at start and every night, and compares the two every week.
    experimental: { incrementalBuild: env('PUBLISHER_INCREMENTAL') === '1' },
    trailingSlash: 'ignore',
    build: { format: 'directory' },
    // No Markdown in the site: nothing to highlight (Shiki inline styles clash with the CSP).
    markdown: { syntaxHighlight: false },

    // CSP in a <meta> tag of every page (script and style hashes are computed by the build).
    // `frame-ancestors` does not work in <meta>; the web server sets X-Frame-Options.
    security: {
        csp: {
            directives: [
                "default-src 'self'",
                "img-src 'self' data:",
                "font-src 'self'",
                "connect-src 'self'",
                "base-uri 'self'",
                "form-action 'self'",
                "object-src 'none'",
            ],
        },
    },

    // A staging site (PUBLIC_NOINDEX=true) must not advertise its pages: no sitemap.
    // Only real, indexable pages are in the sitemap, `lastmod` is the `updatedAt` of the page in the export (a rebuild does not
    // touch the dates of unchanged pages) and translations are listed as alternates (src/lib/cms/sitemap.ts).
    integrations: [
        cms(),
        vue(),
        // @esoul-slot astro-integrations
        ...(noindex ? [] : [sitemap({ filter: sitemapFilter, serialize: sitemapSerialize })]),
    ],

    // Local fonts keep the build hermetic (no Google Fonts). Files live in src/assets/fonts/, not in public/,
    // otherwise they would be copied to the output twice. Source Sans 3 is SIL OFL (see OFL.txt): replace it
    // with the project's own typeface.
    fonts: [
        {
            provider: fontProviders.local(),
            name: 'Source Sans 3',
            cssVariable: '--font-source-sans',
            fallbacks: ['system-ui', 'sans-serif'],
            options: {
                variants: [
                    { src: ['./src/assets/fonts/SourceSans3-Variable.woff2'], weight: '200 900', style: 'normal' },
                    { src: ['./src/assets/fonts/SourceSans3-Italic-Variable.woff2'], weight: '200 900', style: 'italic' },
                ],
            },
        },
    ],

    vite: {
        plugins: [tailwindcss()],
        server: { proxy: { '/_cms': { target: backend, changeOrigin: false } } },
    },
});
