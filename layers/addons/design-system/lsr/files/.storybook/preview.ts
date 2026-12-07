import type { Preview } from '@storybook/vue3-vite';

// The CSS entry of the application (docs/design-system/README.md): the kit's layers and contract, then tokens.css.
// Until the migration renames assets/css/tailwind.css to app.css, this is the Tailwind entry; point it at app.css then.
import '../assets/css/tailwind.css';

const preview: Preview = {
    parameters: {
        controls: { matchers: { color: /(background|color)$/i, date: /Date$/i } },
    },
};

export default preview;
