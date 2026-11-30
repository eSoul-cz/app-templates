<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import UserMenu from '@/components/sign-in/UserMenu.vue';
import { useTranslations } from '@/composables/useTranslations';
import type { SharedData } from '@/payload/types';
import { dashboard } from '@/routes';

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
    <div class="min-h-screen">
        <header class="border-b border-border">
            <div class="mx-auto flex max-w-5xl items-center justify-between px-6 py-3">
                <Link :href="dashboard()" class="text-lg font-semibold tracking-tight">{{ page.props.name }}</Link>
                <UserMenu v-if="page.props.auth.user" :user="page.props.auth.user" />
            </div>
        </header>
        <main id="main" tabindex="-1" class="mx-auto max-w-5xl px-6 py-10">
            <slot />
        </main>
    </div>
</template>
