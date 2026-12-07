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
    document.body.querySelectorAll('[role="menu"]').forEach((menu) => menu.remove());
    vi.restoreAllMocks();
});

const user = { id: 1, name: 'Eva Nováková', email: 'eva@example.com', is_admin: false };

/** Opens the menu the way the menu button pattern says (Enter on the button); the kit's menu renders its items into the body. */
async function openMenu(toggle: HTMLElement | null | undefined): Promise<void> {
    toggle?.dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, cancelable: true, key: 'Enter' }));
    await nextTick();
    await nextTick();
}

describe('AuthenticatedLayout', () => {
    it('keeps the account menu closed until it is opened, and tells assistive technology its state', async () => {
        page = await mountPage(AuthenticatedLayout, { auth: { user } });
        const toggle = page.container.querySelector<HTMLButtonElement>('button[aria-haspopup="menu"]');

        expect(toggle?.textContent).toContain('Eva Nováková');
        expect(toggle?.getAttribute('aria-expanded')).toBe('false');
        expect(document.body.querySelector('[role="menu"]')).toBeNull();

        await openMenu(toggle);

        expect(toggle?.getAttribute('aria-expanded')).toBe('true');
        expect(document.body.querySelector('[role="menu"]')?.textContent).toContain('sign-in.layout.change_password');
    });

    it('signs out by dropping the cached pages and posting to the logout route', async () => {
        const flushAll = vi.spyOn(router, 'flushAll').mockImplementation(() => {});
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        page = await mountPage(AuthenticatedLayout, { auth: { user } });

        await openMenu(page.container.querySelector<HTMLButtonElement>('button[aria-haspopup="menu"]'));
        const signOut = Array.from(document.body.querySelectorAll<HTMLElement>('[role="menuitem"]')).find(
            (item) => item.textContent?.trim() === 'sign-in.layout.sign_out',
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
