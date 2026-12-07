<script setup lang="ts">
/** A horizontally centred column with a maximum width and a gutter. */
withDefaults(
    defineProps<{
        as?: string;
        /** `narrow` is 60 % and `wide` 125 % of the default width (`--center-max-inline-size`). */
        width?: 'narrow' | 'wide';
        /** Centre the text of the content as well. */
        text?: 'center';
    }>(),
    { as: 'div', width: undefined, text: undefined },
);
</script>

<template>
    <component :is="as" class="app-center" :data-width="width" :data-text="text"><slot /></component>
</template>
