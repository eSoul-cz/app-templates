<script setup lang="ts">
import { email } from '@/routes/password';
import { AppButton, AppInput, AppLabel } from '@/design-system';
import AuthLayout from '@/layouts/AuthLayout.vue';
import type { SharedData } from '@/payload/types';
import { login } from '@/routes';
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<SharedData>();
const status = computed(() => page.props.flash.status);
</script>

<template>
    <Head title="Zapomenuté heslo" />
    <AuthLayout title="Zapomenuté heslo" description="Pošleme vám e-mail s odkazem pro nastavení nového hesla.">
        <p v-if="status" class="mb-4 text-sm text-green-700 dark:text-green-400">{{ status }}</p>

        <Form v-bind="email.form()" v-slot="{ errors, processing }" class="flex flex-col gap-4">
            <div class="grid gap-2">
                <AppLabel for="email">E-mail</AppLabel>
                <AppInput id="email" type="email" name="email" required autofocus autocomplete="email" />
                <p v-if="errors.email" class="text-sm text-destructive">{{ errors.email }}</p>
            </div>

            <AppButton type="submit" :disabled="processing">Poslat odkaz</AppButton>
        </Form>

        <p class="mt-4 text-sm"><Link :href="login()" class="underline underline-offset-4">Zpět na přihlášení</Link></p>
    </AuthLayout>
</template>
