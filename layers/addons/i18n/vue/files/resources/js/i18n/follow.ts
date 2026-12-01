import { http, router } from '@inertiajs/vue3';
import type { createCatalog } from './copy';
import { findLocaleByBrowser, readLocaleProp, type LocaleProp } from './locales';

type Catalog = Pick<ReturnType<typeof createCatalog>, 'gettext' | 'setLocale'>;

/**
 * The locale of the first page, from the page Inertia embeds in the document (`<script data-page="app">`), before `createInertiaApp` reads it: the
 * catalog must have the locale loaded when the first page renders. Null without a page or without a valid `locale` prop.
 */
export function readInitialLocale(root: ParentNode = document): LocaleProp | null {
    const text = root.querySelector('script[data-page="app"][type="application/json"]')?.textContent;

    if (!text) {
        return null;
    }

    const page: { props?: { locale?: unknown } } = JSON.parse(text);

    return readLocaleProp(page.props?.locale);
}

/** `<html lang>` and the `hreflang` alternates of the page, which a client-side visit does not get from the server. */
function syncDocument(locale: LocaleProp): void {
    document.documentElement.lang = locale.browser;
    document.head.querySelectorAll('link[rel="alternate"][data-locale-alternate]').forEach((link) => link.remove());

    for (const alternate of locale.alternates) {
        const link = document.createElement('link');
        link.rel = 'alternate';
        link.hreflang = alternate.hreflang;
        link.href = alternate.url;
        link.dataset.localeAlternate = '';
        document.head.append(link);
    }
}

/**
 * Keeps the catalog on the locale the backend answers in (docs/i18n.md): the frontend never decides the locale.
 *
 * A page visit whose response says another locale (`Content-Language`, set by the SetLocale middleware) switches the catalog before Inertia renders
 * the page, so the page never shows a group of the previous locale. A prefetch is not a visit and switches nothing. After every navigation the
 * `locale` prop is checked once more (a prefetched page is applied without a request), and `<html lang>` and the alternates follow it.
 */
export function followBackendLocale(copy: Catalog, initial: LocaleProp | null): void {
    if (initial !== null) {
        syncDocument(initial);
    }

    const client = http.getClient();

    http.setClient({
        async request(config) {
            const response = await client.request(config);
            const isVisit = config.headers?.['X-Inertia'] !== undefined && config.headers['Purpose'] !== 'prefetch';
            const next = isVisit ? findLocaleByBrowser(response.headers['content-language']) : undefined;

            if (next !== undefined && next !== copy.gettext.current) {
                await copy.setLocale(next);
            }

            return response;
        },
    });

    router.on('navigate', (event) => {
        const locale = readLocaleProp(event.detail.page.props.locale);

        if (locale === null) {
            return;
        }

        syncDocument(locale);

        if (locale.catalog !== copy.gettext.current) {
            void copy.setLocale(locale.catalog);
        }
    });
}
