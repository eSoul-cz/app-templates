// Export contract v2 from the backend (GET /cms-api/v1/export), see docs/contract.md.
// Change it in the backend (exporter + golden test), here and in the contract in ONE pull request:
// the build fails on a mismatch on purpose.
import { z } from 'astro/zod';

/** The one contract version the frontend accepts (docs/contract.md); `pnpm contract:check` compares it with the golden file. */
export const SCHEMA_VERSION = 2;

/** Same rule as the backend (`ContentExport::SLUG_PATTERN`): the slug is a path segment of the page URL. */
const SLUG_PATTERN = /^[a-z0-9]+(-[a-z0-9]+)*$/;

/** A language code: lower-case ISO 639-1, with a region only when a site needs two variants of one language (`pt-br`). */
export const LOCALE_PATTERN = /^[a-z]{2}(-[a-z]{2})?$/;
const localeSchema = z.string().regex(LOCALE_PATTERN, { message: 'A language code is a-z{2}, optionally -a-z{2}.' });

/**
 * File URL: `/_cms/<sha256[0:20]>.<ext>` from the backend (the file is already on the site, media.ts checks it),
 * a relative path without scheme and without a leading `/` from the fixture. No `javascript:`, `data:`, `//host`.
 */
const fileUrlSchema = z
    .string()
    .min(1)
    .refine((url) => /^\/_cms\/[a-f0-9]{20}\.[a-z0-9]+$/.test(url) || (!/^[a-z][a-z0-9+.-]*:/i.test(url) && !url.startsWith('/')), {
        message: 'File URL must be /_cms/<hash>.<ext> (backend) or a relative path (fixture).',
    });

/** sha256 of empty content: a failed upload must never reach the site. */
const EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

const sha256Schema = z
    .string()
    .regex(/^[a-f0-9]{64}$/)
    .refine((hash) => hash !== EMPTY_SHA256, { message: 'Empty file: re-upload it in the admin.' });

export const fileSchema = z.object({
    url: fileUrlSchema,
    mime: z.string(),
    bytes: z.number().int().positive(),
    sha256: sha256Schema,
});

export const imageSchema = fileSchema.extend({
    width: z.number().int().positive().nullable(),
    height: z.number().int().positive().nullable(),
});

/** `lang` marks a block inlined from a shared block that fell back to the default language (the block element carries it). */
const blockLang = { lang: localeSchema.optional() };

export const blockSchema = z.discriminatedUnion('type', [
    z.object({ type: z.literal('heading'), level: z.union([z.literal(2), z.literal(3)]), text: z.string().min(1), ...blockLang }),
    /** Plain text; blank lines separate paragraphs. Never HTML. */
    z.object({ type: z.literal('text'), body: z.string().min(1), ...blockLang }),
    z.object({ type: z.literal('image'), image: imageSchema, alt: z.string().min(1), caption: z.string().nullable(), ...blockLang }),
]);

/** A page shown in a language it has no translation in: the default language's page, under the language's prefix. */
export const fallbackSchema = z.object({
    contentLocale: localeSchema,
    /** Site-relative URL of the original page (`/` or `/<slug>/`): the canonical of the fallback page. */
    originalPath: z.string().regex(/^\/([a-z0-9]+(-[a-z0-9]+)*\/)?$/, { message: 'originalPath is / or /<slug>/.' }),
});

export const pageSchema = z.object({
    id: z.number().int(),
    locale: localeSchema,
    /** Shared by every translation of one page. */
    translationKey: z.string().min(1),
    slug: z.string().regex(SLUG_PATTERN, { message: 'Slug may contain only a-z, 0-9 and single hyphens.' }),
    /** The home page of its language is rendered at the language's root (`/`, `/<code>/`); its slug is only an identifier. */
    isHome: z.boolean(),
    /** The header lists the pages of the language with `inMenu`. */
    inMenu: z.boolean(),
    sort: z.number().int(),
    title: z.string().min(1),
    description: z.string().nullable(),
    blocks: z.array(blockSchema),
    // When the content of the page last changed (feeds the sitemap `lastmod`), `noindex` (page left out of sitemap, llms.txt and
    // Markdown) and a page specific Open Graph image (falls back to the site image). Optional, as in v1.
    updatedAt: z.iso.datetime({ offset: true }).optional(),
    noindex: z.boolean().optional(),
    ogImage: imageSchema.nullable().optional(),
    /** `null` for a real page; set on the entry of a page shown in place of a missing translation. */
    fallback: fallbackSchema.nullable(),
});

export const settingsSchema = z.object({
    siteName: z.string().min(1),
    description: z.string().nullable(),
    contactEmail: z.email({ message: 'Contact e-mail is not a valid address.' }).nullable(),
    footerText: z.string().nullable(),
    ogImage: imageSchema.nullable(),
});

/** One language of the site with its settings (fields left empty in the CMS are already the default language's). */
export const siteLocaleSchema = z.object({
    code: localeSchema,
    default: z.boolean(),
    settings: settingsSchema,
});

export const siteSchema = z.object({
    /** `[a-z0-9-]`; the build checks it against SITE_KEY when that is set. */
    key: z.string().regex(/^[a-z0-9]+(-[a-z0-9]+)*$/),
    name: z.string().min(1),
    /** The site's canonical origin in the CMS. */
    url: z.url(),
});

export const exportSchema = z
    .object({
        schemaVersion: z.literal(SCHEMA_VERSION),
        generatedAt: z.string(),
        contentHash: z.string(),
        site: siteSchema,
        locales: z.array(siteLocaleSchema).min(1),
        pages: z.array(pageSchema),
    })
    .superRefine((data, ctx) => {
        const issue = (message: string) => ctx.addIssue({ code: 'custom', message });
        const duplicates = <T extends string | number>(label: string, values: T[]) => {
            for (const value of new Set(values)) {
                if (values.filter((candidate) => candidate === value).length > 1) issue(`Duplicate ${label}: ${value}`);
            }
        };

        const defaults = data.locales.filter((locale) => locale.default);
        if (defaults.length !== 1) issue(`Export must have exactly one default language, not ${defaults.length}.`);
        const defaultCode = defaults[0]?.code;
        const codes = data.locales.map((locale) => locale.code);
        duplicates('language', codes);

        for (const page of data.pages) {
            if (!codes.includes(page.locale)) issue(`Page ${page.id} (${page.slug}) is in ${page.locale}, which is not a language of the site.`);
            if (page.fallback && (page.locale === defaultCode || page.fallback.contentLocale !== defaultCode))
                issue(
                    `Page ${page.id} in ${page.locale} falls back to ${page.fallback.contentLocale}; only another language falls back to the default one.`,
                );
            // The home page lives at its language's root (routes.ts), so its slug is only an identifier and takes no path.
            if (!page.isHome) {
                // The default language lives at the root: a slug equal to a language code would shadow that language's prefix.
                if (page.locale === defaultCode && codes.includes(page.slug)) issue(`Slug ${page.slug} is the code of a language of the site.`);
                if (page.slug === '404') issue(`Slug 404 is the error page of ${page.locale}.`);
                // The Markdown version of the home page is `index.md` of its language.
                if (page.slug === 'index') issue(`Slug index is the Markdown version of the home page of ${page.locale}.`);
            }
        }
        for (const code of codes) {
            const pages = data.pages.filter((page) => page.locale === code);
            const homes = pages.filter((page) => page.isHome).length;
            if (homes !== 1) issue(`Language ${code} must have exactly one home page, not ${homes}.`);
            duplicates(
                `page slug in ${code}`,
                pages.map((page) => page.slug),
            );
            duplicates(
                `page id in ${code}`,
                pages.map((page) => page.id),
            );
            duplicates(
                `translation key in ${code}`,
                pages.map((page) => page.translationKey),
            );
        }
    });

export type CmsFile = z.infer<typeof fileSchema>;
export type CmsImage = z.infer<typeof imageSchema>;
export type CmsBlock = z.infer<typeof blockSchema>;
export type CmsPage = z.infer<typeof pageSchema>;
export type CmsSettings = z.infer<typeof settingsSchema>;
export type CmsSiteLocale = z.infer<typeof siteLocaleSchema>;
export type CmsSite = z.infer<typeof siteSchema>;
export type CmsExport = z.infer<typeof exportSchema>;
