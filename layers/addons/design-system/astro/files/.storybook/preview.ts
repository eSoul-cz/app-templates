import type { Preview } from '@storybook-astro/framework';

// The CSS entry of the application: the layers, then tokens.css (docs/design-system/README.md).
import '../src/styles/global.css';
import { loadPolyfills } from '../src/components/ui/polyfills';
import { fonts } from '../src/config/fonts.mjs';

// The site's fonts: the list is the one astro.config.mjs gives to Astro's Fonts API, which Storybook does not run for a local provider (the framework's
// own font injection cannot read it, and the site's layout renders `<Font>`, not the stories). The files are bundled by Vite, so the rules point at
// their built URLs. Same @font-face and custom property as Astro writes.
const fontFiles = import.meta.glob<string>('../src/assets/fonts/*.woff2', { query: '?url', import: 'default', eager: true });
const fontCss = fonts
    .map((font) => {
        const faces = font.options.variants.map((variant) => {
            const src = variant.src.map((file) => `url(${JSON.stringify(fontFiles[file.replace('./src/', '../src/')])}) format('woff2')`);
            const range = variant.unicodeRange ? `;unicode-range:${variant.unicodeRange.join(',')}` : '';
            return `@font-face{font-family:${JSON.stringify(font.name)};src:${src.join(',')};font-weight:${variant.weight};font-style:${variant.style};font-display:swap${range}}`;
        });
        return [...faces, `:root{${font.cssVariable}:${[JSON.stringify(font.name), ...font.fallbacks].join(', ')}}`].join('\n');
    })
    .join('\n');
document.head.insertAdjacentHTML('beforeend', `<style data-site-fonts>${fontCss}</style>`);

// What the application's entry does: the polyfills first, so a browser without a feature behaves as one with it.
// The attribute tells the keyboard and axe tests (pnpm run test:a11y) that the loader has finished.
void loadPolyfills().then(() => document.documentElement.setAttribute('data-polyfills', 'ready'));

const preview: Preview = {
    parameters: {
        controls: { matchers: { color: /(background|color)$/i, date: /Date$/i } },
    },
};

export default preview;
