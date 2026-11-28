<script setup lang="ts">
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <main class="mx-auto flex min-h-screen max-w-sm flex-col justify-center px-6 py-12">
        <h1 class="text-2xl font-semibold tracking-tight">{{ title }}</h1>
        <p v-if="description" class="mt-1 text-sm text-muted-foreground">{{ description }}</p>
        <div class="mt-6">
            <slot />
        </div>
    </main>
</template>
