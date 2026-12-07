<script setup lang="ts">
import type { Space } from '../types';

/** Children in a row that wraps, with one gap between them: tags, buttons, a toolbar. */
withDefaults(
    defineProps<{
        as?: string;
        gap?: Space;
        /** Alignment on the cross axis; centred by default. */
        align?: 'start' | 'center' | 'end' | 'baseline';
        /** Distribution on the main axis; at the start by default. */
        justify?: 'start' | 'center' | 'end' | 'between';
    }>(),
    { as: 'div', gap: 's', align: undefined, justify: undefined },
);
</script>

<template>
    <component :is="as" class="app-cluster" :data-gap="gap" :data-align="align" :data-justify="justify"><slot /></component>
</template>
