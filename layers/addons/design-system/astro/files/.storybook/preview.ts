import type { Preview } from '@storybook-astro/framework';

// The CSS entry of the application: the layers and the contract, then tokens.css (docs/design-system/README.md).
import '../src/styles/global.css';
import { loadPolyfills } from '../src/components/ui/polyfills';

// What the application's entry does: the polyfills first, so a browser without a feature behaves as one with it.
// The attribute tells the keyboard and axe tests (pnpm run test:a11y) that the loader has finished.
void loadPolyfills().then(() => document.documentElement.setAttribute('data-polyfills', 'ready'));

const preview: Preview = {
    parameters: {
        controls: { matchers: { color: /(background|color)$/i, date: /Date$/i } },
    },
};

export default preview;
