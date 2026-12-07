import type { StorybookConfig } from '@storybook/vue3-vite';

// The Storybook of the design system: the project's composites and the kit's own stories, rendered with the project's tokens.
const config: StorybookConfig = {
    stories: [
        '../resources/js/**/*.stories.ts',
        { directory: '../node_modules/@esoul-cz/ui/stories', files: '**/*.stories.@(ts|js)', titlePrefix: 'Kit' },
    ],
    framework: {
        name: '@storybook/vue3-vite',
        // Its own Vite config: the application's one starts Laravel, Wayfinder (PHP) and Tailwind, which Storybook neither needs nor can run.
        options: { builder: { viteConfigPath: '.storybook/vite.config.ts' } },
    },
    core: { disableTelemetry: true },
};

export default config;
