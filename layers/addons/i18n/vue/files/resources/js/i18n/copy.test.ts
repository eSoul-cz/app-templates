// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';

/**
 * The facade on the generated starter catalog (`php artisan texts:cache:compile` writes it), with a fresh facade per test so nothing is loaded in advance.
 * jsdom, not happy-dom: DOMPurify needs a DOM that supports its tree walk.
 */
async function facade() {
    vi.resetModules();

    const copy = await import('@/i18n/copy');
    await copy.loadTexts(['welcome']);

    return copy;
}

describe('copy facade', () => {
    beforeEach(() => {
        vi.resetModules();
    });

    it('renders a text', async () => {
        const { langText, text } = await facade();

        expect(langText('welcome.title')).toBe(text('welcome.title'));
    });

    it('fills a named placeholder', async () => {
        const { langText, text } = await facade();

        expect(langText('welcome.greeting', { name: 'Ada' })).toBe(text('welcome.greeting').replace('%{name}', 'Ada'));
    });

    it('chooses the plural form by the count', async () => {
        const { langTextPlural, text } = await facade();

        expect(langTextPlural('welcome.steps.one', 'welcome.steps.plural', 1, { count: 1 })).toBe(text('welcome.steps.one').replace('%{count}', '1'));
        expect(langTextPlural('welcome.steps.one', 'welcome.steps.plural', 3, { count: 3 })).toBe(text('welcome.steps.few').replace('%{count}', '3'));
        expect(langTextPlural('welcome.steps.one', 'welcome.steps.plural', 5, { count: 5 })).toBe(
            text('welcome.steps.plural').replace('%{count}', '5'),
        );
    });

    it('keeps the markup of html copy and removes the markup that arrives through a value', async () => {
        const { langHtmlText } = await facade();

        expect(langHtmlText('welcome.intro', { path: 'resources/js/pages/Welcome.vue' })).toContain('<code>resources/js/pages/Welcome.vue</code>');

        const hostile = langHtmlText('welcome.intro', { path: '</code><img src=x onerror=alert(1)><script>alert(2)</script>' });

        expect(hostile).not.toMatch(/<img|<script|onerror|alert/);
    });

    it('throws for a group that is not loaded', async () => {
        const { langText } = await facade();

        expect(() => langText('layout.language')).toThrow();
    });
});
