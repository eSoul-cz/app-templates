import { createCompiledCatalog } from 'lsr-text-catalog/compiled';
import * as generated from './generated/catalog.compiled';
import { sanitizeCopyHtml } from './sanitize';

/** The facade of a production build: the textCatalog Vite plugin redirects `copy.ts` here and expands the literal-key calls into these. */
export const { pgettext, npgettext, htmlPgettext, createCatalog, installCatalog, loadTexts, loadLocale } = createCompiledCatalog({
    ...generated,
    sanitizeHtml: sanitizeCopyHtml,
});
