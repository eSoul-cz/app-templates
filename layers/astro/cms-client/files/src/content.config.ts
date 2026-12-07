// Content from the CMS backend (../backend). The loader fetches the export on build and on dev server start
// (docs/contract.md): the pages of every language, the languages with their settings, and the site.
import { defineCollection } from 'astro:content';
import { z } from 'astro/zod';

import { cmsLoader } from './lib/cms/loader';
import { pageSchema, siteLocaleSchema, siteSchema } from './lib/cms/schema';

export const collections = {
    pages: defineCollection({ loader: cmsLoader('pages'), schema: pageSchema }),
    locales: defineCollection({ loader: cmsLoader('locales'), schema: siteLocaleSchema.extend({ position: z.number().int() }) }),
    site: defineCollection({ loader: cmsLoader('site'), schema: siteSchema }),
};
