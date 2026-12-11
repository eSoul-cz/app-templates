import AppResponsiveNav from './AppResponsiveNav.astro';

// The desktop rendering from 48rem up, the mobile one below it: resize the preview to see the two. Untyped on purpose: @storybook-astro/framework exports no Meta or StoryObj type.
export default {
    title: 'Astro/AppResponsiveNav',
    component: AppResponsiveNav,
    args: {
        slots: {
            desktop:
                '<nav aria-label="Main"><ul class="app-cluster"><li><a href="#one">One</a></li><li><a href="#two">Two</a></li><li><a href="#three">Three</a></li></ul></nav>',
            mobile: '<nav aria-label="Main (mobile)"><ul class="app-stack"><li><a href="#one">One</a></li><li><a href="#two">Two</a></li><li><a href="#three">Three</a></li></ul></nav>',
        },
    },
};

export const Default = {};
