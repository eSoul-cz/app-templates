import LayoutExample from './LayoutExample.astro';

// The layout primitives are classes (`layout.css`), written straight into markup; each story passes the markup of one of them.
const items = (count: number) => Array.from({ length: count }, (_, index) => `<p>Item ${index + 1}</p>`).join('');

export default {
    title: 'Astro/Layout',
    component: LayoutExample,
};

export const Stack = { args: { html: `<div class="app-stack" data-gap="m"><h2>A stack</h2>${items(3)}</div>` } };

export const Cluster = { args: { html: `<div class="app-cluster" data-gap="s" data-justify="between">${items(5)}</div>` } };

export const Grid = { args: { html: `<div class="app-grid" data-gap="l" data-min="m">${items(6)}</div>` } };

// `data-columns="1 2 3"` is one column, two from the medium breakpoint and three from the large one.
export const GridWithColumns = { args: { html: `<div class="app-grid" data-columns="1 2 3">${items(6)}</div>` } };

export const GridWithTwoNumbers = { args: { html: `<div class="app-grid" data-columns="2 4">${items(8)}</div>` } };

export const Sidebar = {
    args: {
        html: '<div class="app-sidebar" data-gap="l"><nav class="app-sidebar__side">Side column</nav><main class="app-sidebar__content">Content column</main></div>',
    },
};

export const SidebarAtTheEnd = {
    args: {
        html: '<div class="app-sidebar" data-gap="l"><main class="app-sidebar__content">Content column</main><aside class="app-sidebar__side">Side column</aside></div>',
    },
};

export const Center = {
    args: {
        html: '<div class="app-center" data-width="narrow" data-text="center"><h2>A centred column</h2><p>Narrow, with a gutter.</p></div>',
    },
};
