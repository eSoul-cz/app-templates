<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { useId } from 'vue';

import { store } from '@/actions/App/Infrastructure/Http/Controllers/Auth/AuthenticatedSessionController';
import FormField from '@/components/sign-in/FormField.vue';
import StatusMessage from '@/components/sign-in/StatusMessage.vue';
import SubmitButton from '@/components/sign-in/SubmitButton.vue';
import { useTranslations } from '@/composables/useTranslations';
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

const rememberId = useId();
const rememberHintId = `${rememberId}-hint`;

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

    <h1 class="text-xl font-semibold tracking-tight">{{ t('sign-in.login.title') }}</h1>
    <p class="mt-1 text-sm text-muted-foreground">{{ t('sign-in.login.description') }}</p>

    <StatusMessage v-if="status" class="mt-4">{{ status }}</StatusMessage>

    <form class="mt-6 grid gap-5" novalidate @submit.prevent="submit">
        <FormField
            v-model="form.email"
            name="email"
            type="email"
            :label="t('sign-in.login.email')"
            autocomplete="username"
            required
            autofocus
            :error="form.errors.email"
        />
        <FormField
            v-model="form.password"
            name="password"
            type="password"
            :label="t('sign-in.login.password')"
            autocomplete="current-password"
            required
            :error="form.errors.password"
        />

        <div class="grid gap-1">
            <div class="flex items-center gap-2">
                <input
                    :id="rememberId"
                    v-model="form.remember"
                    type="checkbox"
                    name="remember"
                    :aria-describedby="rememberHintId"
                    class="size-4 rounded border-input"
                />
                <label :for="rememberId" class="text-sm font-medium">{{ t('sign-in.login.remember') }}</label>
            </div>
            <p :id="rememberHintId" class="pl-6 text-sm text-muted-foreground">{{ t('sign-in.login.remember_hint') }}</p>
        </div>

        <SubmitButton :processing="form.processing">{{ t('sign-in.login.submit') }}</SubmitButton>

        <Link :href="passwordRoutes.request()" class="justify-self-center text-sm underline underline-offset-4">{{ t('sign-in.login.forgot') }}</Link>
    </form>
</template>
