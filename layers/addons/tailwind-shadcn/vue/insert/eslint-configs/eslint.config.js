{
    // Application code uses the design system through its public entry point (`@/design-system`) only.
    files: ['resources/js/**/*.{ts,vue}'],
    ignores: ['resources/js/design-system/**'],
    rules: {
        'no-restricted-imports': [
            'error',
            {
                patterns: [
                    {
                        group: ['@/design-system/ui', '@/design-system/ui/**'],
                        message: 'Private design-system primitives are not application APIs. Import from "@/design-system" instead.',
                    },
                ],
            },
        ],
    },
},
{
    // The design system is domain-independent: no pages, application components, routes or Inertia.
    files: ['resources/js/design-system/**/*.{ts,vue}'],
    rules: {
        'no-restricted-imports': [
            'error',
            {
                patterns: [
                    {
                        group: ['@inertiajs/*', '@/pages/*', '@/components/*', '@/layouts/*', '@/actions/*', '@/routes', '@/routes/*', '@/wayfinder', '@/wayfinder/*'],
                        message: 'Keep application composition outside the design system and pass data or content through props and slots instead.',
                    },
                ],
            },
        ],
    },
},
