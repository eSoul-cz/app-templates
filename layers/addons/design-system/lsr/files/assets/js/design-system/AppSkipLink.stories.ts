import type { Meta, StoryObj } from '@storybook/vue3-vite';

import AppSkipLink from './AppSkipLink.vue';

const meta = {
    title: 'Composites/AppSkipLink',
    component: AppSkipLink,
    parameters: { docs: { description: { component: 'Visible only while it has the focus: press Tab once.' } } },
} satisfies Meta<typeof AppSkipLink>;

export default meta;

export const Default: StoryObj<typeof meta> = {
    render: () => ({
        components: { AppSkipLink },
        template: '<AppSkipLink>Skip to content</AppSkipLink><main id="main" tabindex="-1"><h1>Content</h1></main>',
    }),
};
