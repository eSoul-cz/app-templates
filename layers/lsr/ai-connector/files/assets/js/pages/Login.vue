<script setup lang="ts">
import { AppButton } from '@/design-system';
import { Head, useForm } from '@inertiajs/vue3';

// The server also sends the layout props (errors, notices, flashMessages); they are not rendered here.
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    next: string;
    error: '' | 'invalid' | 'throttled';
    text: Record<string, string>;
}>();

const form = useForm({ email: '', password: '', next: props.next });

function submit(): void {
    form.post('/login');
}
</script>

<template>
    <Head :title="text.title" />
    <main class="mx-auto flex min-h-dvh max-w-sm flex-col justify-center gap-4 p-8">
        <h1 class="text-2xl font-semibold tracking-tight">{{ text.title }}</h1>
        <p v-if="error" role="alert" class="text-sm text-red-600">{{ text[error] }}</p>
        <form class="flex flex-col gap-3" @submit.prevent="submit">
            <label class="flex flex-col gap-1 text-sm">
                {{ text.email }}
                <input v-model="form.email" type="email" name="email" autocomplete="username" required class="rounded-md border px-3 py-2" />
            </label>
            <label class="flex flex-col gap-1 text-sm">
                {{ text.password }}
                <input
                    v-model="form.password"
                    type="password"
                    name="password"
                    autocomplete="current-password"
                    required
                    class="rounded-md border px-3 py-2"
                />
            </label>
            <AppButton type="submit" :disabled="form.processing">{{ text.submit }}</AppButton>
        </form>
    </main>
</template>
