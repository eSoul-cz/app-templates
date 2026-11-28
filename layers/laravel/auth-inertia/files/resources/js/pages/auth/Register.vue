<script setup lang="ts">
import { AppButton, AppInput, AppLabel } from '@/design-system';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { login } from '@/routes';
import { Form, Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Registrace" />
    <AuthLayout title="Registrace" description="Vytvořte si účet.">
        <!-- A plain URL: Wayfinder generates no action while the route does not exist (AUTH_REGISTRATION_ENABLED=false). -->
        <Form
            action="/register"
            method="post"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <div class="grid gap-2">
                <AppLabel for="name">Jméno</AppLabel>
                <AppInput id="name" type="text" name="name" required autofocus autocomplete="name" />
                <p v-if="errors.name" class="text-sm text-destructive">{{ errors.name }}</p>
            </div>

            <div class="grid gap-2">
                <AppLabel for="email">E-mail</AppLabel>
                <AppInput id="email" type="email" name="email" required autocomplete="email" />
                <p v-if="errors.email" class="text-sm text-destructive">{{ errors.email }}</p>
            </div>

            <div class="grid gap-2">
                <AppLabel for="password">Heslo</AppLabel>
                <AppInput id="password" type="password" name="password" required autocomplete="new-password" />
                <p v-if="errors.password" class="text-sm text-destructive">{{ errors.password }}</p>
            </div>

            <div class="grid gap-2">
                <AppLabel for="password_confirmation">Heslo znovu</AppLabel>
                <AppInput id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" />
            </div>

            <AppButton type="submit" :disabled="processing">Vytvořit účet</AppButton>
        </Form>

        <p class="mt-4 text-sm"><Link :href="login()" class="underline underline-offset-4">Už mám účet</Link></p>
    </AuthLayout>
</template>
