<script setup lang="ts">
import { AppButton, AppInput, AppLabel } from '@/design-system';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { update } from '@/routes/password';
import { Form, Head } from '@inertiajs/vue3';

defineProps<{
    token: string;
    email: string | null;
}>();
</script>

<template>
    <Head title="Nové heslo" />
    <AuthLayout title="Nové heslo" description="Zadejte nové heslo.">
        <Form
            v-bind="update.form()"
            :transform="(data) => ({ ...data, token })"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <div class="grid gap-2">
                <AppLabel for="email">E-mail</AppLabel>
                <AppInput id="email" type="email" name="email" :default-value="email ?? ''" required autocomplete="email" />
                <p v-if="errors.email" class="text-sm text-destructive">{{ errors.email }}</p>
            </div>

            <div class="grid gap-2">
                <AppLabel for="password">Nové heslo</AppLabel>
                <AppInput id="password" type="password" name="password" required autofocus autocomplete="new-password" />
                <p v-if="errors.password" class="text-sm text-destructive">{{ errors.password }}</p>
            </div>

            <div class="grid gap-2">
                <AppLabel for="password_confirmation">Nové heslo znovu</AppLabel>
                <AppInput id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" />
            </div>

            <AppButton type="submit" :disabled="processing">Nastavit heslo</AppButton>
        </Form>
    </AuthLayout>
</template>
