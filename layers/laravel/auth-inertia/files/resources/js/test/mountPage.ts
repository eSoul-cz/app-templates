import { createInertiaApp } from '@inertiajs/vue3';
import type { Component, DefineComponent } from 'vue';
import { createApp, h, nextTick } from 'vue';

export interface MountedPage {
    container: HTMLElement;
    unmount: () => void;
}

/**
 * Mounts an Inertia page component without its layout, as the page of an initial visit. The shared props are the ones the
 * pages read; `translations` is empty, so every text shows as its key and the tests need no copy of the lang files.
 */
export async function mountPage(component: Component, props: Record<string, unknown> = {}, url = '/'): Promise<MountedPage> {
    const container = document.createElement('div');
    container.id = `page-${Math.random().toString(36).slice(2)}`;
    document.body.append(container);
    window.history.replaceState({}, '', url);
    window.sessionStorage.clear();

    let app: ReturnType<typeof createApp> | undefined;

    // The initial visit renders the page once more when Inertia has taken over the history; wait for it, or a test types into a form that is replaced.
    const initialVisit = new Promise((resolve) => document.addEventListener('inertia:navigate', resolve, { once: true }));

    await createInertiaApp({
        id: container.id,
        progress: false,
        page: {
            component: 'Test',
            url,
            version: null,
            rescuedProps: [],
            flash: {},
            rememberedState: {},
            props: { name: 'App', auth: { user: null }, translations: {}, errors: {}, ...props },
        },
        resolve: () => ({ ...component, layout: undefined }) as unknown as DefineComponent,
        setup: ({ el, App, props: appProps, plugin }) => {
            app = createApp({ render: () => h(App, appProps) });
            app.use(plugin).mount(el);
        },
    });
    await initialVisit;
    await nextTick();

    return {
        container,
        unmount: () => {
            app?.unmount();
            container.remove();
        },
    };
}

/** Types into a field the way a user does, so `v-model` sees it. */
export async function type(container: HTMLElement, name: string, value: string): Promise<void> {
    const input = container.querySelector<HTMLInputElement>(`input[name="${name}"]`);

    if (input === null) {
        throw new Error(`No input named "${name}".`);
    }

    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await nextTick();
}

export async function submit(container: HTMLElement): Promise<void> {
    const form = container.querySelector('form');

    if (form === null) {
        throw new Error('No form.');
    }

    form.dispatchEvent(new SubmitEvent('submit', { bubbles: true, cancelable: true }));
    await nextTick();
}
