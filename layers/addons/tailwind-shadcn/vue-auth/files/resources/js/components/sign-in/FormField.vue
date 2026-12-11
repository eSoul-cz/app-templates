<script setup lang="ts">
import { computed, useId } from 'vue';

const props = withDefaults(
    defineProps<{
        name: string;
        label: string;
        type?: 'text' | 'email' | 'password';
        autocomplete?: string;
        error?: string;
        hint?: string;
        required?: boolean;
        autofocus?: boolean;
        readonly?: boolean;
    }>(),
    { type: 'text' },
);

const model = defineModel<string>({ required: true });

const id = useId();
const hintId = `${id}-hint`;
const errorId = `${id}-error`;

// The hint and the error are both read after the label when the field gets the focus.
const describedBy = computed(() => [props.hint ? hintId : null, props.error ? errorId : null].filter(Boolean).join(' ') || undefined);
</script>

<template>
    <div class="grid gap-2">
        <label :for="id" class="text-sm font-medium">{{ label }}</label>
        <input
            :id="id"
            v-model="model"
            :name="name"
            :type="type"
            :autocomplete="autocomplete"
            :required="required"
            :autofocus="autofocus"
            :readonly="readonly"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="describedBy"
            class="h-10 w-full rounded-md border border-input bg-background px-3 text-sm read-only:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none aria-invalid:border-destructive"
        />
        <p v-if="hint" :id="hintId" class="text-sm text-muted-foreground">{{ hint }}</p>
        <p v-if="error" :id="errorId" class="text-sm text-destructive">{{ error }}</p>
    </div>
</template>
