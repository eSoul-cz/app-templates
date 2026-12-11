// @vitest-environment happy-dom

import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { login } from '@/routes';
import passwordRoutes from '@/routes/password';
import { mountPage, submit, type, type MountedPage } from '@/test/mountPage';

import ForgotPassword from './ForgotPassword.vue';

let page: MountedPage | undefined;

afterEach(() => {
    page?.unmount();
    page = undefined;
    vi.restoreAllMocks();
});

describe('auth/ForgotPassword', () => {
    it('requests the reset link for the typed address', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        page = await mountPage(ForgotPassword, {}, passwordRoutes.request().url);

        await type(page.container, 'email', 'eva@example.com');
        await submit(page.container);

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(passwordRoutes.email().url);
        expect(post.mock.calls[0][1]).toMatchObject({ email: 'eva@example.com' });
    });

    it('shows the answer of the server and a way back to the login', async () => {
        page = await mountPage(ForgotPassword, { status: 'If an account exists, we sent a link.' }, passwordRoutes.request().url);

        expect(page.container.querySelector('[role="status"]')?.textContent?.trim()).toBe('If an account exists, we sent a link.');
        expect(Array.from(page.container.querySelectorAll('a')).map((link) => link.getAttribute('href'))).toContain(login().url);
    });
});
