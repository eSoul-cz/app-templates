<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';

import { store } from '@/actions/App/Infrastructure/Http/Controllers/Auth/AuthenticatedSessionController';
import { useTranslations } from '@/composables/useTranslations';
import { AppAlert, AppButton, AppCheckbox, AppLink, AppTextField } from '@/design-system';
import AuthLayout from '@/layouts/AuthLayout.vue';
import passwordRoutes from '@/routes/password';

defineProps<{
    status?: string;
}>();

defineOptions({ layout: AuthLayout });

const { t } = useTranslations();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit(): void {
    // Replaces the login entry of the history, so Back from the application never shows the login form to a signed-in user.
    form.submit(store(), {
        replace: true,
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head :title="t('sign-in.login.title')" />

    <div class="app-stack">
        <h1>{{ t('sign-in.login.title') }}</h1>
        <p>{{ t('sign-in.login.description') }}</p>

        <AppAlert v-if="status">{{ status }}</AppAlert>

        <form novalidate @submit.prevent="submit">
            <div class="app-stack">
                <AppTextField
                    v-model="form.email"
                    name="email"
                    type="email"
                    :label="t('sign-in.login.email')"
                    autocomplete="username"
                    required
                    autofocus
                    :error="form.errors.email"
                />
                <AppTextField
                    v-model="form.password"
                    name="password"
                    type="password"
                    :label="t('sign-in.login.password')"
                    autocomplete="current-password"
                    required
                    :error="form.errors.password"
                />
                <AppCheckbox v-model="form.remember" name="remember" :label="t('sign-in.login.remember')" :hint="t('sign-in.login.remember_hint')" />

                <AppButton type="submit" :loading="form.processing">{{ t('sign-in.login.submit') }}</AppButton>

                <AppLink :as="Link" :href="passwordRoutes.request().url">{{ t('sign-in.login.forgot') }}</AppLink>
            </div>
        </form>
    </div>
</template>
