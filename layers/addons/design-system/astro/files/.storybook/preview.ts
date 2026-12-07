import type { Preview } from '@storybook-astro/framework';

// The CSS entry of the site: the kit's layers and contract, then tokens.css (docs/design-system/README.md).
import '../src/styles/global.css';

const preview: Preview = {
    parameters: {
        controls: { matchers: { color: /(background|color)$/i, date: /Date$/i } },
    },
};

export default preview;
