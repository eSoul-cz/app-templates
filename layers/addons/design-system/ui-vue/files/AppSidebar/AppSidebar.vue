<script setup lang="ts">
import type { Space } from '../types';

/**
 * A side column and a content column. The side column keeps its width (`--sidebar-inline-size`) and the content takes the rest;
 * when the content would get narrower than half the row, the two stack.
 */
withDefaults(
    defineProps<{
        as?: string;
        gap?: Space;
        /** Which side the `sidebar` slot is on. */
        side?: 'start' | 'end';
    }>(),
    { as: 'div', gap: 'm', side: 'start' },
);
</script>

<template>
    <component :is="as" class="app-sidebar" :data-gap="gap">
        <div v-if="side === 'start'" class="app-sidebar__side"><slot name="sidebar" /></div>
        <div class="app-sidebar__content"><slot /></div>
        <div v-if="side === 'end'" class="app-sidebar__side"><slot name="sidebar" /></div>
    </component>
</template>
