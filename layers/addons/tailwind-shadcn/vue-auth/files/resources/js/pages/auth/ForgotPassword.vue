<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';

import FormField from '@/components/sign-in/FormField.vue';
import StatusMessage from '@/components/sign-in/StatusMessage.vue';
import SubmitButton from '@/components/sign-in/SubmitButton.vue';
import { useTranslations } from '@/composables/useTranslations';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { login } from '@/routes';
import passwordRoutes from '@/routes/password';

defineProps<{
    status?: string;
}>();

defineOptions({ layout: AuthLayout });

const { t } = useTranslations();

const form = useForm({
    email: '',
});

function submit(): void {
    form.submit(passwordRoutes.email());
}
</script>

<template>
    <Head :title="t('sign-in.forgot.title')" />

    <h1 class="text-xl font-semibold tracking-tight">{{ t('sign-in.forgot.title') }}</h1>
    <p class="mt-1 text-sm text-muted-foreground">{{ t('sign-in.forgot.description') }}</p>

    <StatusMessage v-if="status" class="mt-4">{{ status }}</StatusMessage>

    <form class="mt-6 grid gap-5" novalidate @submit.prevent="submit">
        <FormField
            v-model="form.email"
            name="email"
            type="email"
            :label="t('sign-in.forgot.email')"
            autocomplete="email"
            required
            autofocus
            :error="form.errors.email"
        />

        <SubmitButton :processing="form.processing">{{ t('sign-in.forgot.submit') }}</SubmitButton>

        <Link :href="login()" class="justify-self-center text-sm underline underline-offset-4">{{ t('sign-in.forgot.back') }}</Link>
    </form>
</template>
