<script setup lang="ts">
// A link that is visible only while it has the focus: the first stop of a page, to the element with the id `main`.
defineProps<{
    href?: string;
}>();
</script>

<template>
    <a class="app-skip-link" :href="href ?? '#main'"><slot /></a>
</template>

<style scoped>
@layer components {
    .app-skip-link {
        position: absolute;
        inset-block-start: var(--space-xs);
        inset-inline-start: var(--space-xs);
        z-index: var(--z-overlay);
        padding: var(--space-xs) var(--space-s);
        border-radius: var(--radius-control);
        background: var(--surface);
        color: var(--text);
        transform: translateY(-200%);
    }

    .app-skip-link:focus-visible {
        transform: none;
    }
}
</style>
