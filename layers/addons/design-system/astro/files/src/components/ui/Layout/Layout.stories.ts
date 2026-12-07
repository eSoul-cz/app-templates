import AppCenter from '../AppCenter/AppCenter.astro';
import AppCluster from '../AppCluster/AppCluster.astro';
import AppGrid from '../AppGrid/AppGrid.astro';
import AppSidebar from '../AppSidebar/AppSidebar.astro';
import AppStack from '../AppStack/AppStack.astro';

const items = (count: number) => Array.from({ length: count }, (_, index) => `<p>Item ${index + 1}</p>`).join('');

export default {
    title: 'Astro/Layout',
    component: AppStack,
};

export const Stack = { args: { gap: 'm', slots: { default: `<h2>A stack</h2>${items(3)}` } } };

export const Cluster = {
    render: () => ({ component: AppCluster, props: { gap: 's', justify: 'between' }, slots: { default: items(5) } }),
};

export const Grid = {
    render: () => ({ component: AppGrid, props: { gap: 'l', min: 'm' }, slots: { default: items(6) } }),
};

export const Sidebar = {
    render: () => ({
        component: AppSidebar,
        props: { gap: 'l' },
        slots: { sidebar: '<nav>Side column</nav>', default: '<main>Content column</main>' },
    }),
};

export const Center = {
    render: () => ({
        component: AppCenter,
        props: { width: 'narrow', text: 'center' },
        slots: { default: '<h2>A centred column</h2><p>Narrow, with a gutter.</p>' },
    }),
};
