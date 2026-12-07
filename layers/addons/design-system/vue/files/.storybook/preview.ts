import type { Preview } from '@storybook/vue3-vite';

// The CSS entry of the application: the kit's layers and contract, then tokens.css (docs/design-system/README.md).
import '../resources/css/app.css';

const preview: Preview = {
    parameters: {
        controls: { matchers: { color: /(background|color)$/i, date: /Date$/i } },
    },
};

export default preview;
