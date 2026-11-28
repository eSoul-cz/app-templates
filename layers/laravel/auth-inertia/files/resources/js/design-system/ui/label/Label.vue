<script setup lang="ts">
import { cn } from '@/utils/classes';
import { Label, type LabelProps } from 'reka-ui';
import type { HTMLAttributes } from 'vue';

const props = defineProps<LabelProps & { class?: HTMLAttributes['class'] }>();
</script>

<template>
    <Label data-slot="label" :for="props.for" :as="props.as" :as-child="props.asChild" :class="cn('text-sm leading-none font-medium select-none', props.class)">
        <slot />
    </Label>
</template>
