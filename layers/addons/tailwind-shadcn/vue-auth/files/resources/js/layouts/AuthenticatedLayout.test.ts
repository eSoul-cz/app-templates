// @vitest-environment happy-dom

import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import { logout } from '@/routes';
import { mountPage, type MountedPage } from '@/test/mountPage';

import AuthenticatedLayout from './AuthenticatedLayout.vue';

let page: MountedPage | undefined;

afterEach(() => {
    page?.unmount();
    page = undefined;
    vi.restoreAllMocks();
});

const user = { id: 1, name: 'Eva Nováková', email: 'eva@example.com', is_admin: false };

describe('AuthenticatedLayout', () => {
    it('keeps the account menu closed until it is opened, and tells assistive technology its state', async () => {
        page = await mountPage(AuthenticatedLayout, { auth: { user } });
        const toggle = page.container.querySelector<HTMLButtonElement>('button[aria-controls]');

        expect(toggle?.textContent?.trim()).toBe('Eva Nováková');
        expect(toggle?.getAttribute('aria-label')).toContain('Eva Nováková');
        expect(toggle?.getAttribute('aria-expanded')).toBe('false');
        expect(page.container.querySelector('[id="' + toggle?.getAttribute('aria-controls') + '"]')).toBeNull();

        toggle?.click();
        await nextTick();

        expect(toggle?.getAttribute('aria-expanded')).toBe('true');
        expect(page.container.textContent).toContain('eva@example.com');
    });

    it('signs out by dropping the cached pages and posting to the logout route', async () => {
        const flushAll = vi.spyOn(router, 'flushAll').mockImplementation(() => {});
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        page = await mountPage(AuthenticatedLayout, { auth: { user } });

        page.container.querySelector<HTMLButtonElement>('button[aria-controls]')?.click();
        await nextTick();
        const signOut = Array.from(page.container.querySelectorAll('button')).find(
            (button) => button.textContent?.trim() === 'sign-in.layout.sign_out',
        );
        signOut?.click();

        expect(flushAll).toHaveBeenCalledTimes(1);
        expect(post).toHaveBeenCalledWith(logout().url);
    });

    it('has a skip link to the main landmark', async () => {
        page = await mountPage(AuthenticatedLayout, { auth: { user } });

        expect(page.container.querySelector('a[href="#main"]')).not.toBeNull();
        expect(page.container.querySelector('main#main')).not.toBeNull();
    });
});
