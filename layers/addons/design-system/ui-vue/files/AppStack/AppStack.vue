<script setup lang="ts">
import type { Space } from '../types';

/** Children in a column with one gap between them. */
withDefaults(
    defineProps<{
        /** The element to render, for example `ul`, `section` or `nav`. */
        as?: string;
        gap?: Space;
        /** Alignment on the cross axis; stretches by default. */
        align?: 'start' | 'center' | 'end' | 'stretch';
    }>(),
    { as: 'div', gap: 'm', align: undefined },
);
</script>

<template>
    <component :is="as" class="app-stack" :data-gap="gap" :data-align="align"><slot /></component>
</template>
