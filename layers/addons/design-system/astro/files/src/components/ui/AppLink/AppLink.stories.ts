import AppLink from '../AppLink/AppLink.astro';

export default {
    title: 'Astro/AppLink',
    component: AppLink,
    args: {
        href: '#target',
        variant: 'plain',
        buttonVariant: 'primary',
        size: 'm',
        slots: { default: 'Read the guide' },
    },
    argTypes: {
        variant: { control: 'inline-radio', options: ['plain', 'button'] },
        buttonVariant: { control: 'select', options: ['primary', 'secondary', 'ghost', 'danger'] },
        size: { control: 'inline-radio', options: ['s', 'm', 'l'] },
    },
};

export const Plain = {};
export const ButtonLike = { args: { variant: 'button' } };
export const ButtonLikeSecondary = { args: { variant: 'button', buttonVariant: 'secondary' } };
