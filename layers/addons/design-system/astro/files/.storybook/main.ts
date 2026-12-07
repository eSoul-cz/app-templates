import { vue } from '@storybook-astro/framework/integrations';
import type { StorybookConfig } from '@storybook-astro/framework';

// The Storybook of the design system: the stories of the components (the template's and the site's own), rendered with the site's tokens.
const config: StorybookConfig = {
    stories: ['../src/**/*.stories.@(ts|js)'],
    framework: {
        name: '@storybook-astro/framework',
        // The Vue components render through the Vue integration; Astro components render through Astro itself.
        options: { integrations: [vue()] },
    },
    core: { disableTelemetry: true },
};

export default config;
