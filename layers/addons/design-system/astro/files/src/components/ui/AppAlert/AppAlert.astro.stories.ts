import AppAlert from '../AppAlert/AppAlert.astro';

// Rendered by Astro itself (@storybook-astro/framework). Untyped on purpose: that package exports no Meta or StoryObj type.
export default {
    title: 'Astro/AppAlert',
    component: AppAlert,
    args: {
        tone: 'info',
        title: 'Heads up',
        slots: { default: 'Your changes are saved as a draft until you publish them.' },
    },
    argTypes: { tone: { control: 'inline-radio', options: ['info', 'success', 'warning', 'danger'] } },
};

export const Info = {};
export const Success = { args: { tone: 'success', title: 'Saved' } };
export const Warning = { args: { tone: 'warning', title: 'Almost full' } };
export const Danger = { args: { tone: 'danger', title: 'Payment failed' } };
