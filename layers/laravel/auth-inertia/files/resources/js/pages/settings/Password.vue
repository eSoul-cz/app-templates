<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

import FormField from '@/components/sign-in/FormField.vue';
import StatusMessage from '@/components/sign-in/StatusMessage.vue';
import SubmitButton from '@/components/sign-in/SubmitButton.vue';
import { useTranslations } from '@/composables/useTranslations';
import AuthenticatedLayout from '@/layouts/AuthenticatedLayout.vue';
import passwordRoutes from '@/routes/password';

defineProps<{
    mustChangePassword: boolean;
    status?: string;
}>();

defineOptions({ layout: AuthenticatedLayout });

const { t } = useTranslations();

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.submit(passwordRoutes.update(), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: (errors) => {
            if (errors.current_password) {
                form.reset('current_password');
            }

            if (errors.password) {
                form.reset('password', 'password_confirmation');
            }
        },
    });
}
</script>

<template>
    <Head :title="t('sign-in.password.title')" />

    <div class="max-w-md">
        <h1 class="text-2xl font-semibold tracking-tight">{{ t('sign-in.password.title') }}</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ t('sign-in.password.description') }}</p>

        <StatusMessage v-if="mustChangePassword" class="mt-4">{{ t('sign-in.password.forced') }}</StatusMessage>
        <StatusMessage v-else-if="status" class="mt-4">{{ status }}</StatusMessage>

        <form class="mt-6 grid gap-5" novalidate @submit.prevent="submit">
            <FormField
                v-model="form.current_password"
                name="current_password"
                type="password"
                :label="t('sign-in.password.current_password')"
                autocomplete="current-password"
                required
                :error="form.errors.current_password"
            />
            <FormField
                v-model="form.password"
                name="password"
                type="password"
                :label="t('sign-in.password.password')"
                :hint="t('sign-in.password.password_hint')"
                autocomplete="new-password"
                required
                :error="form.errors.password"
            />
            <FormField
                v-model="form.password_confirmation"
                name="password_confirmation"
                type="password"
                :label="t('sign-in.password.password_confirmation')"
                autocomplete="new-password"
                required
                :error="form.errors.password_confirmation"
            />

            <div>
                <SubmitButton :processing="form.processing">{{ t('sign-in.password.submit') }}</SubmitButton>
            </div>
        </form>
    </div>
</template>
