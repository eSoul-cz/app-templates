            // A component of the design system has no effect of its own beyond its CSS import: marked side-effect free, the build drops the ones a page does not use
            // when it imports from the entry point (`@/design-system`), together with the engine (reka-ui) and the CSS that only they bring.
            {
                name: 'design-system:side-effects',
                config: () => ({
                    build: {
                        rollupOptions: {
                            treeshake: {
                                moduleSideEffects: (id: string) => !id.includes('/design-system/ui/') || /\.css(\?|$)/.test(id),
                            },
                        },
                    },
                }),
            },
