// The languages this frontend has interface texts for. The CMS decides which languages a site has; a build whose export
// has a language that is missing here fails and names it (src/lib/cms/client.ts). Add a language: copy en.ts, translate it
// and list it below.
import { cs } from './cs';
import { en, type Dictionary } from './en';

export type { Dictionary };

export const dictionaries: Record<string, Dictionary> = { en, cs };

export function dictionary(locale: string): Dictionary {
    const found = dictionaries[locale];
    if (!found) throw new Error(`No interface texts for the language "${locale}": add src/i18n/${locale}.ts and list it in src/i18n/locales.ts.`);
    return found;
}
