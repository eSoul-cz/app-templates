<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { useTranslations } from '@/composables/useTranslations';
import AuthenticatedLayout from '@/layouts/AuthenticatedLayout.vue';
import type { SharedData } from '@/payload/types';

defineOptions({ layout: AuthenticatedLayout });

const page = usePage<SharedData>();
const { t } = useTranslations();

const name = computed(() => page.props.auth.user?.name ?? '');
</script>

<template>
    <Head :title="t('sign-in.dashboard.title')" />

    <h1 class="text-2xl font-semibold tracking-tight">{{ t('sign-in.dashboard.title') }}</h1>
    <p class="mt-2">{{ t('sign-in.dashboard.greeting', { name }) }}</p>
    <p class="mt-2 text-muted-foreground">{{ t('sign-in.dashboard.description') }}</p>
</template>
