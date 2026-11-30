<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import { useTranslations } from '@/composables/useTranslations';
import type { SharedData } from '@/payload/types';
import { login } from '@/routes';

const page = usePage<SharedData>();
const { t } = useTranslations();
</script>

<template>
    <a
        href="#main"
        class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:rounded-md focus:bg-background focus:px-3 focus:py-2 focus:text-sm"
    >
        {{ t('sign-in.layout.skip_to_content') }}
    </a>
    <div class="flex min-h-screen flex-col items-center justify-center gap-6 bg-muted px-6 py-12">
        <Link :href="login()" class="text-lg font-semibold tracking-tight">{{ page.props.name }}</Link>
        <main id="main" tabindex="-1" class="w-full max-w-sm rounded-lg border border-border bg-card p-6 text-card-foreground shadow-sm">
            <slot />
        </main>
    </div>
</template>
