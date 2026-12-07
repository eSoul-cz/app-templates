{
    // Application code uses the design system through its public entry point (`@/design-system`) only.
    files: ['assets/js/**/*.{ts,vue}'],
    ignores: ['assets/js/design-system/**'],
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
    // The design system is domain-independent: no pages, application components, layouts or Inertia.
    files: ['assets/js/design-system/**/*.{ts,vue}'],
    rules: {
        'no-restricted-imports': [
            'error',
            {
                patterns: [
                    {
                        group: ['@inertiajs/*', '@/pages/*', '@/components/*', '@/layouts/*'],
                        message: 'Keep application composition outside the design system and pass data or content through props and slots instead.',
                    },
                ],
            },
        ],
    },
},
