<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import { AppButton, AppCenter, AppStack } from '@/design-system';

// The server also sends the layout props (errors, notices, flashMessages); they are not rendered here.
defineOptions({ inheritAttrs: false });

defineProps<{
    appName: string;
}>();
</script>

<template>
    <Head title="Home" />
    <AppCenter as="main" width="narrow">
        <AppStack align="start">
            <h1>{{ appName || 'LSR app' }}</h1>
            <p>Latte, LSR, RoadRunner, Inertia (Vue 3) and the eSoul design system are running. Edit assets/js/pages/Home.vue to get started.</p>
            <AppButton href="https://inertiajs.com" target="_blank" rel="noreferrer">Inertia docs</AppButton>
        </AppStack>
    </AppCenter>
</template>
