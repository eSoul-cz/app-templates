<script setup lang="ts">
import { AppButton, AppInput, AppLabel } from '@/design-system';
import { store } from '@/actions/Laravel/Fortify/Http/Controllers/AuthenticatedSessionController';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { request } from '@/routes/password';
import type { SharedData } from '@/payload/types';
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<SharedData>();
const status = computed(() => page.props.flash.status);
</script>

<template>
    <Head title="Přihlášení" />
    <AuthLayout title="Přihlášení" description="Zadejte svůj e-mail a heslo.">
        <p v-if="status" class="mb-4 text-sm text-green-700 dark:text-green-400">{{ status }}</p>

        <Form v-bind="store.form()" :reset-on-success="['password']" v-slot="{ errors, processing }" class="flex flex-col gap-4">
            <div class="grid gap-2">
                <AppLabel for="email">E-mail</AppLabel>
                <AppInput id="email" type="email" name="email" required autofocus autocomplete="email" />
                <p v-if="errors.email" class="text-sm text-destructive">{{ errors.email }}</p>
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <AppLabel for="password">Heslo</AppLabel>
                    <Link :href="request()" class="text-sm underline underline-offset-4">Zapomenuté heslo</Link>
                </div>
                <AppInput id="password" type="password" name="password" required autocomplete="current-password" />
                <p v-if="errors.password" class="text-sm text-destructive">{{ errors.password }}</p>
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" value="1" />
                Zůstat přihlášen
            </label>

            <AppButton type="submit" :disabled="processing">Přihlásit se</AppButton>
        </Form>
    </AuthLayout>
</template>
