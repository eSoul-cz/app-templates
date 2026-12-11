// @vitest-environment happy-dom

import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vitest';

import passwordRoutes from '@/routes/password';
import { mountPage, submit, type, type MountedPage } from '@/test/mountPage';

import ResetPassword from './ResetPassword.vue';

let page: MountedPage | undefined;

afterEach(() => {
    page?.unmount();
    page = undefined;
    vi.restoreAllMocks();
});

describe('auth/ResetPassword', () => {
    it('shows the address of the link read-only and asks for a new password', async () => {
        page = await mountPage(ResetPassword, { token: 'abc', email: 'eva@example.com' });

        expect(page.container.querySelector<HTMLInputElement>('input[name="email"]')?.readOnly).toBe(true);
        expect(page.container.querySelector<HTMLInputElement>('input[name="email"]')?.value).toBe('eva@example.com');
        expect(page.container.querySelector('input[name="password"]')?.getAttribute('autocomplete')).toBe('new-password');
        expect(page.container.querySelector('input[name="password_confirmation"]')?.getAttribute('autocomplete')).toBe('new-password');
    });

    it('posts the token, the address and the new password', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        page = await mountPage(ResetPassword, { token: 'abc', email: 'eva@example.com' });

        await type(page.container, 'password', 'a-new-password-1');
        await type(page.container, 'password_confirmation', 'a-new-password-1');
        await submit(page.container);

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(passwordRoutes.store().url);
        expect(post.mock.calls[0][1]).toMatchObject({
            token: 'abc',
            email: 'eva@example.com',
            password: 'a-new-password-1',
            password_confirmation: 'a-new-password-1',
        });
    });
});
