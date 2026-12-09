// The site's fonts, the one list: astro.config.mjs gives it to Astro's Fonts API (with the `local` provider) and the Storybook preview
// (.storybook/preview.ts) writes the same @font-face rules. Plain data, so that the browser can import it.
// Files live in src/assets/fonts/, not in public/, otherwise they would be copied to the output twice. Source Sans 3 is SIL OFL (see OFL.txt):
// replace it with the project's own typeface.
export const fonts = [
    {
        name: 'Source Sans 3',
        cssVariable: '--font-source-sans',
        fallbacks: ['system-ui', 'sans-serif'],
        options: {
            variants: [
                { src: ['./src/assets/fonts/SourceSans3-Variable.woff2'], weight: '200 900', style: 'normal' },
                { src: ['./src/assets/fonts/SourceSans3-Italic-Variable.woff2'], weight: '200 900', style: 'italic' },
            ],
        },
    },
];
