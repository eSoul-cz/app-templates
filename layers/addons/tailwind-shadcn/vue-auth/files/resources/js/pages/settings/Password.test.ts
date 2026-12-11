// @vitest-environment happy-dom

import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vitest';

import passwordRoutes from '@/routes/password';
import { mountPage, submit, type, type MountedPage } from '@/test/mountPage';

import Password from './Password.vue';

let page: MountedPage | undefined;

afterEach(() => {
    page?.unmount();
    page = undefined;
    vi.restoreAllMocks();
});

describe('settings/Password', () => {
    it('asks for the current password and a new one with the right autocomplete hints', async () => {
        page = await mountPage(Password, { mustChangePassword: false }, passwordRoutes.edit().url);

        expect(page.container.querySelector('input[name="current_password"]')?.getAttribute('autocomplete')).toBe('current-password');
        expect(page.container.querySelector('input[name="password"]')?.getAttribute('autocomplete')).toBe('new-password');
        expect(page.container.querySelector('input[name="password_confirmation"]')?.getAttribute('autocomplete')).toBe('new-password');
        expect(page.container.querySelector('[role="status"]')).toBeNull();
    });

    it('says why the password must be changed when the change is forced', async () => {
        page = await mountPage(Password, { mustChangePassword: true }, passwordRoutes.edit().url);

        expect(page.container.querySelector('[role="status"]')?.textContent?.trim()).toBe('sign-in.password.forced');
    });

    it('shows the status after the password was changed', async () => {
        page = await mountPage(Password, { mustChangePassword: false, status: 'Your password has been updated.' }, passwordRoutes.edit().url);

        expect(page.container.querySelector('[role="status"]')?.textContent?.trim()).toBe('Your password has been updated.');
    });

    it('changes the password with a PUT to the update action', async () => {
        const put = vi.spyOn(router, 'put').mockImplementation(() => {});
        page = await mountPage(Password, { mustChangePassword: false }, passwordRoutes.edit().url);

        await type(page.container, 'current_password', 'old-password-123');
        await type(page.container, 'password', 'a-new-password-1');
        await type(page.container, 'password_confirmation', 'a-new-password-1');
        await submit(page.container);

        expect(put).toHaveBeenCalledTimes(1);
        expect(put.mock.calls[0][0]).toBe(passwordRoutes.update().url);
        expect(put.mock.calls[0][1]).toMatchObject({
            current_password: 'old-password-123',
            password: 'a-new-password-1',
            password_confirmation: 'a-new-password-1',
        });
    });
});
