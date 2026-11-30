import { usePage } from '@inertiajs/vue3';

import type { SharedData } from '@/payload/types';

type Replacements = Record<string, string | number>;

/**
 * Looks a key up in the texts the server shares (`translations`, from lang/<locale>/*.php): `sign-in.login.title` is
 * `lang/<locale>/sign-in.php` → `ui` → `login` → `title`, the `ui` group of the file being the part meant for the pages.
 * `:name` in a text is replaced like Laravel's `__()` does. An unknown key is returned as it is, so a missing text is visible.
 */
export function translate(translations: Record<string, unknown>, key: string, replacements: Replacements = {}): string {
    let value: unknown = translations;

    for (const part of key.split('.')) {
        value = typeof value === 'object' && value !== null ? (value as Record<string, unknown>)[part] : undefined;
    }

    if (typeof value !== 'string') {
        return key;
    }

    return Object.entries(replacements).reduce((text, [name, replacement]) => text.replaceAll(`:${name}`, () => String(replacement)), value);
}

export function useTranslations() {
    const page = usePage<SharedData>();

    return {
        t: (key: string, replacements: Replacements = {}): string => translate(page.props.translations, key, replacements),
    };
}
