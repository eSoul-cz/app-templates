import { createRuntimeCatalog } from 'lsr-text-catalog/runtime';
import * as generated from './generated/catalog';
import { sanitizeCopyHtml } from './sanitize';

/**
 * The one way to text: `langText`, `langTextPlural` and `langHtmlText` (docs/i18n.md). The runtime facade is the development one; the textCatalog Vite plugin
 * swaps it for `copy.compiled.ts` in a build and replaces the literal-key calls.
 */
export const { text, langText, langTextPlural, langHtmlText, createCatalog, installCatalog, loadTexts, loadLocale } = createRuntimeCatalog({
    ...generated,
    sanitizeHtml: sanitizeCopyHtml,
});

export type { HtmlTextKey, TextGroup, TextKey } from './generated/catalog';
