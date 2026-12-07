import { vue } from '@storybook-astro/framework/integrations';
import type { StorybookConfig } from '@storybook-astro/framework';

// The Storybook of the design system: the project's composites and the kit's own stories, rendered with the project's tokens.
const config: StorybookConfig = {
    stories: [
        '../src/**/*.stories.@(ts|js)',
        { directory: '../node_modules/@esoul-cz/ui/stories', files: '**/*.stories.@(ts|js)', titlePrefix: 'Kit' },
    ],
    framework: {
        name: '@storybook-astro/framework',
        // The kit's Vue components render through the Vue integration; Astro components render through Astro itself.
        options: { integrations: [vue()] },
    },
    core: { disableTelemetry: true },
};

export default config;
