// `vue-tsc` (the second half of `pnpm run check`) does not understand `.astro` files, but the entry point of the design system
// (`components/ui/index.ts`) re-exports some. `astro check` resolves them for real; this declaration only lets `vue-tsc` pass them as components.
declare module '*.astro' {
    const component: (props: Record<string, unknown>) => unknown;
    export default component;
}
