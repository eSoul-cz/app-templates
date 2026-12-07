import { describe, expect, it } from 'vitest';

import { pageToMarkdown } from './markdown';
import type { CmsPage } from './schema';

const image = { url: '/_cms/43afcbd55d743fb5511a.png', mime: 'image/png', bytes: 326, sha256: 'a'.repeat(64), width: 16, height: 9 };

const page: CmsPage = {
    id: 1,
    locale: 'en',
    translationKey: 'about',
    slug: 'about',
    isHome: false,
    inMenu: true,
    sort: 10,
    title: 'About us',
    description: 'We write\nsmall software.',
    blocks: [
        { type: 'heading', level: 2, text: 'Our story' },
        { type: 'text', body: 'First paragraph.\r\n\r\n\r\nSecond paragraph.' },
        { type: 'image', image, alt: 'A gradient', caption: 'Tiny' },
        { type: 'heading', level: 3, text: 'Details' },
    ],
    fallback: null,
};

describe('pageToMarkdown', () => {
    it('renders the title, the description and every block with absolute image URLs', () => {
        expect(pageToMarkdown(page, new URL('https://example.com'))).toBe(
            [
                '# About us',
                '> We write small software.',
                '## Our story',
                'First paragraph.\n\nSecond paragraph.',
                '![A gradient](https://example.com/_cms/43afcbd55d743fb5511a.png)\n\n*Tiny*',
                '### Details',
            ].join('\n\n') + '\n',
        );
    });

    it('omits the description line and the caption when there are none', () => {
        const bare: CmsPage = { ...page, description: null, blocks: [{ type: 'image', image, alt: 'A gradient', caption: null }] };

        expect(pageToMarkdown(bare, new URL('https://example.com'))).toBe(
            '# About us\n\n![A gradient](https://example.com/_cms/43afcbd55d743fb5511a.png)\n',
        );
    });
});
