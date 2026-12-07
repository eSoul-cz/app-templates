import type { Meta, StoryObj } from '@storybook/vue3';
import { h, type VNodeChild } from 'vue';
import AppCenter from '../AppCenter/AppCenter.vue';
import AppCluster from '../AppCluster/AppCluster.vue';
import AppGrid from '../AppGrid/AppGrid.vue';
import AppSidebar from '../AppSidebar/AppSidebar.vue';
import AppStack from '../AppStack/AppStack.vue';

// The layout primitives arrange; the placeholders below are plain elements whose look comes from the base layer only.
const items = (count: number): VNodeChild[] => Array.from({ length: count }, (_, index) => h('p', `Item ${index + 1}`));

const meta = {
    title: 'Layout/Primitives',
    // Rendered by Vue also where the Storybook framework is @storybook-astro/framework (the Astro projects); other frameworks ignore it.
    parameters: { renderer: 'vue' },
    component: AppStack,
} satisfies Meta<typeof AppStack>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Stack: Story = {
    args: { gap: 'm' },
    render: (args) => ({ setup: () => () => h(AppStack, args, () => [h('h2', 'A stack'), ...items(3)]) }),
};

export const Cluster: Story = {
    render: () => ({
        setup: () => () => h(AppCluster, { gap: 's', justify: 'between' }, () => items(5)),
    }),
};

export const Grid: Story = {
    render: () => ({
        setup: () => () => h(AppGrid, { gap: 'l', min: 'm' }, () => items(6)),
    }),
};

export const Sidebar: Story = {
    render: () => ({
        setup: () => () => h(AppSidebar, { gap: 'l' }, { sidebar: () => h('nav', 'Side column'), default: () => h('main', 'Content column') }),
    }),
};

export const SidebarAtTheEnd: Story = {
    render: () => ({
        setup: () => () =>
            h(AppSidebar, { gap: 'l', side: 'end' }, { sidebar: () => h('aside', 'Side column'), default: () => h('main', 'Content column') }),
    }),
};

export const Center: Story = {
    render: () => ({
        setup: () => () => h(AppCenter, { width: 'narrow', text: 'center' }, () => [h('h2', 'A centred column'), h('p', 'Narrow, with a gutter.')]),
    }),
};
