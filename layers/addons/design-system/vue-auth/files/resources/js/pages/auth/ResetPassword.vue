<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';

import { useTranslations } from '@/composables/useTranslations';
import { AppButton, AppTextField } from '@/design-system';
import AuthLayout from '@/layouts/AuthLayout.vue';
import passwordRoutes from '@/routes/password';

const props = defineProps<{
    token: string;
    email: string;
}>();

defineOptions({ layout: AuthLayout });

const { t } = useTranslations();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.submit(passwordRoutes.store(), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head :title="t('sign-in.reset.title')" />

    <div class="app-stack">
        <h1>{{ t('sign-in.reset.title') }}</h1>

        <form novalidate @submit.prevent="submit">
            <div class="app-stack">
                <AppTextField
                    v-model="form.email"
                    name="email"
                    type="email"
                    :label="t('sign-in.reset.email')"
                    autocomplete="username"
                    readonly
                    :error="form.errors.email"
                />
                <AppTextField
                    v-model="form.password"
                    name="password"
                    type="password"
                    :label="t('sign-in.reset.password')"
                    :hint="t('sign-in.reset.password_hint')"
                    autocomplete="new-password"
                    required
                    autofocus
                    :error="form.errors.password"
                />
                <AppTextField
                    v-model="form.password_confirmation"
                    name="password_confirmation"
                    type="password"
                    :label="t('sign-in.reset.password_confirmation')"
                    autocomplete="new-password"
                    required
                    :error="form.errors.password_confirmation"
                />

                <AppButton type="submit" :loading="form.processing">{{ t('sign-in.reset.submit') }}</AppButton>
            </div>
        </form>
    </div>
</template>
