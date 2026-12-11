            // A component of the design system has no effect of its own beyond its CSS import: marked side-effect free, the build drops the ones a page does not use
            // when it imports from the entry point (`@/design-system`), together with the engine (reka-ui) and the CSS that only they bring.
            {
                name: 'design-system:side-effects',
                config: () => ({
                    build: {
                        rolldownOptions: {
                            treeshake: {
                                moduleSideEffects: (id: string) => !id.includes('/design-system/ui/') || /\.css(\?|$)/.test(id),
                            },
                        },
                    },
                }),
            },
            // The CSS of the components is split by what pages use, in larger modules instead of one small file per component: the bundler puts every component a page uses into `design-system`
            // (one JS and one CSS file, loaded after the global entry's CSS) and the components that need the menu engine (reka-ui and the libraries it brings) into `design-system-engine`,
            // so a page that does not render the menu never loads the engine. A page that uses only a few components still loads the whole group: tune the groups as the pages grow
            // (docs/design-system/README.md, "CSS"): an own widget built on reka-ui joins the engine group in its `test`, a heavy widget that only some pages use gets a group of its own.
            {
                name: 'design-system:chunks',
                config: () => ({
                    build: {
                        rolldownOptions: {
                            output: {
                                codeSplitting: {
                                    groups: [
                                        {
                                            name: 'design-system-engine',
                                            test: /\/design-system\/ui\/AppMenu\/|\/node_modules\/(reka-ui|@floating-ui|@internationalized|@tanstack\/vue-virtual|@vueuse|aria-hidden|defu|ohash)\//,
                                            priority: 2,
                                            includeDependenciesRecursively: false,
                                        },
                                        { name: 'design-system', test: /\/design-system\/ui\//, priority: 1, includeDependenciesRecursively: false },
                                    ],
                                },
                            },
                        },
                    },
                }),
            },
