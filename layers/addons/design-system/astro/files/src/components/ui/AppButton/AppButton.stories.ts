import AppButton from '../AppButton/AppButton.astro';

// Rendered by Astro itself (@storybook-astro/framework). Untyped on purpose: that package exports no Meta or StoryObj type.
export default {
    title: 'Astro/AppButton',
    component: AppButton,
    args: { variant: 'primary', size: 'm', slots: { default: 'Save changes' } },
    argTypes: {
        variant: { control: 'select', options: ['primary', 'secondary', 'ghost', 'danger'] },
        size: { control: 'inline-radio', options: ['s', 'm', 'l'] },
    },
};

export const Primary = {};
export const Secondary = { args: { variant: 'secondary' } };
export const Ghost = { args: { variant: 'ghost' } };
export const Danger = { args: { variant: 'danger' } };
export const Disabled = { args: { disabled: true } };
export const Loading = { args: { loading: true } };
export const AsLink = { args: { href: '#target' } };
