<script setup lang="ts">
import type { Space } from '../types';

/** Children in columns of equal width; as many as fit at the minimum width. */
withDefaults(
    defineProps<{
        as?: string;
        gap?: Space;
        /** The narrowest a column gets before the grid drops one: `s` 10rem, `m` 16rem, `l` 24rem. */
        min?: 's' | 'm' | 'l';
        /** `fit` keeps empty tracks, so a short last row stays as narrow as the rows above it. */
        fill?: 'fit';
    }>(),
    { as: 'div', gap: 'm', min: undefined, fill: undefined },
);
</script>

<template>
    <component :is="as" class="app-grid" :data-gap="gap" :data-min="min" :data-fill="fill"><slot /></component>
</template>
