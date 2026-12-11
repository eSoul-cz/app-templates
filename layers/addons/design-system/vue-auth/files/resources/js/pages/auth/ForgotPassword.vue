<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';

import { useTranslations } from '@/composables/useTranslations';
import { AppAlert, AppButton, AppLink, AppTextField } from '@/design-system';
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

    <div class="app-stack">
        <h1>{{ t('sign-in.forgot.title') }}</h1>
        <p>{{ t('sign-in.forgot.description') }}</p>

        <AppAlert v-if="status">{{ status }}</AppAlert>

        <form novalidate @submit.prevent="submit">
            <div class="app-stack">
                <AppTextField
                    v-model="form.email"
                    name="email"
                    type="email"
                    :label="t('sign-in.forgot.email')"
                    autocomplete="email"
                    required
                    autofocus
                    :error="form.errors.email"
                />

                <AppButton type="submit" :loading="form.processing">{{ t('sign-in.forgot.submit') }}</AppButton>

                <AppLink :as="Link" :href="login().url">{{ t('sign-in.forgot.back') }}</AppLink>
            </div>
        </form>
    </div>
</template>
