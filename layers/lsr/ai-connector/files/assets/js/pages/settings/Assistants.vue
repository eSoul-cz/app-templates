<script setup lang="ts">
import { AppButton } from '@/design-system';
import { Head, router } from '@inertiajs/vue3';

defineOptions({ inheritAttrs: false });

defineProps<{
    userName: string;
    connections: { clientId: string; name: string; scopes: string[]; connectedAt: string; lastUsedAt: string | null }[];
    text: Record<string, string>;
}>();

function revoke(clientId: string): void {
    router.post('/settings/assistants/revoke', { client_id: clientId });
}

function logout(): void {
    router.post('/logout');
}

function formatDate(value: string): string {
    return new Date(value).toLocaleString();
}
</script>

<template>
    <Head :title="text.title" />
    <main class="mx-auto flex min-h-dvh max-w-2xl flex-col gap-4 p-8">
        <header class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold tracking-tight">{{ text.title }}</h1>
            <AppButton variant="outline" @click="logout">{{ text.logout }} ({{ userName }})</AppButton>
        </header>
        <p v-if="connections.length === 0" class="text-sm text-muted-foreground">{{ text.empty }}</p>
        <ul class="flex flex-col gap-3">
            <li v-for="connection in connections" :key="connection.clientId" class="flex items-start justify-between gap-4 rounded-md border p-4">
                <div class="flex flex-col gap-1 text-sm">
                    <strong>{{ connection.name }}</strong>
                    <span>{{ text.scopes }}: {{ connection.scopes.join(', ') }}</span>
                    <span>{{ text.connected }}: {{ formatDate(connection.connectedAt) }}</span>
                    <span>{{ text.last_used }}: {{ connection.lastUsedAt ? formatDate(connection.lastUsedAt) : text.never }}</span>
                </div>
                <AppButton variant="destructive" @click="revoke(connection.clientId)">{{ text.revoke }}</AppButton>
            </li>
        </ul>
    </main>
</template>
