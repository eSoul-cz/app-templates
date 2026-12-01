import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import type { CatalogLocale, LocaleProp } from '@/i18n/locales';
import { update } from '@/routes/locale';

/**
 * The locale of the page (the shared `locale` prop) and the language switch. The switch is a request to the backend, which stores the choice and
 * answers with the same page in the chosen locale; the catalog, `<html lang>` and the URL follow that answer (resources/js/i18n/follow.ts).
 */
export function useLocale() {
    const page = usePage<{ locale: LocaleProp }>();
    const locale = computed(() => page.props.locale);

    function switchLocale(target: CatalogLocale): void {
        router.post(update().url, { locale: target });
    }

    return { locale, switchLocale };
}
