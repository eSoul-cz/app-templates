<script setup lang="ts">
import { AppButton } from '@/design-system';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/payload/types';
import { logout as logoutRoute } from '@/routes';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage<SharedData>();
const user = computed(() => page.props.auth.user);
const connectedAssistantsUrl = computed(() => page.props.connectedAssistantsUrl ?? null);

function logout(): void {
    router.post(logoutRoute());
}
</script>

<template>
    <Head title="Účet" />
    <AppLayout>
        <h1 class="text-3xl font-semibold tracking-tight">{{ user?.name }}</h1>
        <p class="mt-2 text-muted-foreground">{{ user?.email }}</p>

        <p v-if="connectedAssistantsUrl" class="mt-6">
            <Link :href="connectedAssistantsUrl" class="underline underline-offset-4">Připojení asistenti</Link>
        </p>

        <div class="mt-6">
            <AppButton variant="outline" type="button" @click="logout">Odhlásit se</AppButton>
        </div>
    </AppLayout>
</template>
