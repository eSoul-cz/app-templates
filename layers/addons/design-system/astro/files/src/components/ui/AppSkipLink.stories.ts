import AppSkipLink from './AppSkipLink.astro';

// Visible only while it has the focus: press Tab once in the preview.
// Untyped on purpose: @storybook-astro/framework exports no Meta or StoryObj type.
export default {
    title: 'Composites/AppSkipLink',
    component: AppSkipLink,
    args: { slots: { default: 'Skip to content' } },
};

export const Default = {};
