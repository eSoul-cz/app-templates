import { describe, expect, it } from 'vitest';

import { buildLlmsTxt } from './llms';

describe('buildLlmsTxt', () => {
    it('lists the site name, the description and every indexable page with its description', () => {
        const text = buildLlmsTxt({
            siteName: 'Example',
            description: 'A short  description.',
            pages: [
                { url: 'https://example.com/', title: 'Home', description: 'The home page.' },
                { url: 'https://example.com/about/', title: 'About', description: null },
            ],
        });

        expect(text).toBe(
            [
                '# Example',
                '',
                '> A short description.',
                '',
                '## Pages',
                '',
                '- [Home](https://example.com/): The home page.',
                '- [About](https://example.com/about/)',
                '',
            ].join('\n'),
        );
    });

    it('never lists a noindex page', () => {
        const text = buildLlmsTxt({
            siteName: 'Example',
            description: null,
            pages: [
                { url: 'https://example.com/', title: 'Home', description: 'Home.' },
                { url: 'https://example.com/thanks/', title: 'Thanks', description: 'Thanks.', noindex: true },
            ],
        });

        expect(text).toContain('https://example.com/)');
        expect(text).not.toContain('thanks');
    });

    it('groups the pages under their section, in the order the sections first appear', () => {
        const text = buildLlmsTxt({
            siteName: 'Example',
            description: null,
            pages: [
                { url: 'https://example.com/', title: 'Home', description: null, section: 'English' },
                { url: 'https://example.com/cs/', title: 'Úvod', description: null, section: 'Čeština' },
                { url: 'https://example.com/about/', title: 'About', description: null, section: 'English' },
            ],
        });

        expect(text).toBe(
            [
                '# Example',
                '',
                '## English',
                '',
                '- [Home](https://example.com/)',
                '- [About](https://example.com/about/)',
                '',
                '## Čeština',
                '',
                '- [Úvod](https://example.com/cs/)',
                '',
            ].join('\n'),
        );
    });

    it('omits the page section when nothing is indexable', () => {
        expect(buildLlmsTxt({ siteName: 'Example', description: null, pages: [] })).toBe('# Example\n');
    });
});
