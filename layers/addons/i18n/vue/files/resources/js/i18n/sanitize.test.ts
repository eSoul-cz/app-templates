// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { sanitizeCopyHtml } from './sanitize';

describe('sanitizeCopyHtml', () => {
    it.each([
        ['/kontakt', true],
        ['#sekce', true],
        ['?tab=1', true],
        ['https://example.com/x', true],
        ['mailto:me@example.com', true],
        ['kontakt', false],
        ['../x', false],
        ['//evil.example', false],
        ['/\\evil.example', false],
        ['/\t/evil.example', false],
        ['http://example.com', false],
    ])('keeps the link target %j only in a form the compiler accepts (%s)', (target, stays) => {
        const link = document.createElement('a');
        link.setAttribute('href', target);
        link.textContent = 'x';

        expect(sanitizeCopyHtml(link.outerHTML).includes('href=')).toBe(stays);
    });
});
