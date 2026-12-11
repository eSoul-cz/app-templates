// @vitest-environment happy-dom

import { router } from '@inertiajs/vue3';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { store } from '@/actions/App/Infrastructure/Http/Controllers/Auth/AuthenticatedSessionController';
import { login } from '@/routes';
import passwordRoutes from '@/routes/password';
import { mountPage, submit, type, type MountedPage } from '@/test/mountPage';

import Login from './Login.vue';

let page: MountedPage | undefined;

afterEach(() => {
    page?.unmount();
    page = undefined;
    vi.restoreAllMocks();
});

describe('auth/Login', () => {
    it('labels the fields and asks the browser for the right credentials', async () => {
        page = await mountPage(Login, {}, login.url());

        for (const [name, autocomplete] of [
            ['email', 'username'],
            ['password', 'current-password'],
        ]) {
            const input = page.container.querySelector<HTMLInputElement>(`input[name="${name}"]`);

            expect(input?.getAttribute('autocomplete')).toBe(autocomplete);
            expect(input?.required).toBe(true);
            expect(page.container.querySelector(`label[for="${input?.id}"]`)).not.toBeNull();
        }

        expect(page.container.querySelector('input[name="password"]')?.getAttribute('type')).toBe('password');
        expect(page.container.querySelectorAll('h1')).toHaveLength(1);
    });

    it('does not keep the user signed in unless they ask, and explains the option', async () => {
        page = await mountPage(Login, {}, login.url());

        const remember = page.container.querySelector<HTMLInputElement>('input[name="remember"]');
        const hint = page.container.querySelector(`#${CSS.escape(remember?.getAttribute('aria-describedby') ?? '')}`);

        expect(remember?.checked).toBe(false);
        expect(hint?.textContent).toBe('sign-in.login.remember_hint');
    });

    it('signs in by posting to the login action and replaces the login entry of the history', async () => {
        const post = vi.spyOn(router, 'post').mockImplementation(() => {});
        page = await mountPage(Login, {}, login.url());

        await type(page.container, 'email', 'eva@example.com');
        await type(page.container, 'password', 'a-long-password-1');
        await submit(page.container);

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe(store.url());
        expect(post.mock.calls[0][1]).toMatchObject({ email: 'eva@example.com', password: 'a-long-password-1', remember: false });
        expect(post.mock.calls[0][2]?.replace).toBe(true);
    });

    it('links to the password reset and not to a registration', async () => {
        page = await mountPage(Login, {}, login.url());

        const hrefs = Array.from(page.container.querySelectorAll('a')).map((link) => link.getAttribute('href'));

        expect(hrefs).toContain(passwordRoutes.request().url);
        expect(hrefs.filter((href) => href?.includes('register'))).toEqual([]);
    });

    it('shows the status the server flashed as a status message', async () => {
        page = await mountPage(Login, { status: 'Your password has been reset.' }, login.url());

        expect(page.container.querySelector('[role="status"]')?.textContent?.trim()).toBe('Your password has been reset.');
    });
});
