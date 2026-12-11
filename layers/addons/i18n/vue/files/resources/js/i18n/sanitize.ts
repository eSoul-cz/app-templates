import createDOMPurify, { type Config, type DOMPurify } from 'dompurify';

/**
 * The allow-list of `html` copy: what the compiler accepts in a NEON `html` leaf, and what App\Infrastructure\Localization\CatalogHtmlSanitizer
 * keeps on the PHP side. Change both together.
 */
const attributesByTag: Record<string, readonly string[]> = {
    a: ['href', 'rel', 'target', 'title'],
    abbr: ['title'],
    br: [],
    code: [],
    em: [],
    i: [],
    small: [],
    span: [],
    strong: [],
    sub: [],
    sup: [],
};

const config: Config = {
    ALLOWED_TAGS: Object.keys(attributesByTag),
    ALLOWED_ATTR: ['href', 'rel', 'target', 'title'],
    ALLOW_DATA_ATTR: false,
    ALLOW_ARIA_ATTR: false,
    // Links relative to the site (`/`, `#`, `?`) and https, mailto and tel; nothing else: no path relative to the page, and no
    // protocol-relative `//host` or `/\host` (browsers read a backslash as a slash). CatalogHtmlSanitizer::LINK_TARGET is the same rule.
    ALLOWED_URI_REGEXP: /^(?:https:|mailto:|tel:|\/(?![/\\])|#|\?)/i,
};

let purifier: DOMPurify | undefined;

/** One instance of our own, created on first use (it needs a DOM), so no other use of DOMPurify shares its hooks. */
function instance(): DOMPurify {
    if (purifier === undefined) {
        purifier = createDOMPurify(window);

        // Where DOMPurify cannot run it hands the input back unchanged; refuse instead.
        if (!purifier.isSupported) {
            throw new Error('DOMPurify is not supported in this environment; refusing to return unsanitized HTML.');
        }

        purifier.addHook('uponSanitizeAttribute', (node, data) => {
            if (!attributesByTag[node.nodeName.toLowerCase()]?.includes(data.attrName)) {
                data.keepAttr = false;
            }
        });
    }

    return purifier;
}

/** Sanitizes the final output of an `html` key, after translation and interpolation. */
export function sanitizeCopyHtml(html: string): string {
    return instance().sanitize(html, config);
}
