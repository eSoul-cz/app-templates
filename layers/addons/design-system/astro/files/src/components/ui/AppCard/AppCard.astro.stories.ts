import { inColumns } from '../storyLayouts';
import AppCard from '../AppCard/AppCard.astro';

export default {
    // A card in a grid of three columns, as on a site.
    decorators: [inColumns('1 2 3')],
    title: 'Astro/AppCard',
    component: AppCard,
    args: {
        as: 'article',
        variant: 'outlined',
        slots: {
            heading: '<h2>Team plan</h2>',
            default: '<p>Up to ten members, shared projects and a monthly invoice.</p>',
            footer: '<a href="#choose">Choose</a>',
        },
    },
    argTypes: { variant: { control: 'inline-radio', options: ['outlined', 'raised'] } },
};

export const Outlined = {};
export const Raised = { args: { variant: 'raised' } };
export const BodyOnly = {
    args: { slots: { default: '<p>Up to ten members, shared projects and a monthly invoice.</p>' } },
};
