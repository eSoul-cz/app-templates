<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

import { useTranslations } from '@/composables/useTranslations';
import { AppAlert, AppButton, AppTextField } from '@/design-system';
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

    <div class="app-center" data-width="narrow">
        <div class="app-stack">
            <h1>{{ t('sign-in.password.title') }}</h1>
            <p>{{ t('sign-in.password.description') }}</p>

            <AppAlert v-if="mustChangePassword">{{ t('sign-in.password.forced') }}</AppAlert>
            <AppAlert v-else-if="status" tone="success">{{ status }}</AppAlert>

            <form novalidate @submit.prevent="submit">
                <div class="app-stack">
                    <AppTextField
                        v-model="form.current_password"
                        name="current_password"
                        type="password"
                        :label="t('sign-in.password.current_password')"
                        autocomplete="current-password"
                        required
                        :error="form.errors.current_password"
                    />
                    <AppTextField
                        v-model="form.password"
                        name="password"
                        type="password"
                        :label="t('sign-in.password.password')"
                        :hint="t('sign-in.password.password_hint')"
                        autocomplete="new-password"
                        required
                        :error="form.errors.password"
                    />
                    <AppTextField
                        v-model="form.password_confirmation"
                        name="password_confirmation"
                        type="password"
                        :label="t('sign-in.password.password_confirmation')"
                        autocomplete="new-password"
                        required
                        :error="form.errors.password_confirmation"
                    />

                    <AppButton type="submit" :loading="form.processing">{{ t('sign-in.password.submit') }}</AppButton>
                </div>
            </form>
        </div>
    </div>
</template>
