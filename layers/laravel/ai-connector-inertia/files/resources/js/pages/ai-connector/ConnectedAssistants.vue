<script setup lang="ts">
import { AppButton } from '@/design-system';
import AppLayout from '@/layouts/AppLayout.vue';
import type { SharedData } from '@/payload/types';
import { account } from '@/routes';
import { index, revoke as revokeRoute } from '@/routes/ai-connector/assistants';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Connection {
    key: string;
    clientId: string;
    clientName: string;
    userId: number;
    userName: string;
    scopes: string[];
    connectedAt: string;
    lastUsedAt: string | null;
}

/** The `ai-connector.page.*` strings of the core (Czech or English by the locale). */
interface Labels {
    title: string;
    description: string;
    client: string;
    user: string;
    scopes: string;
    connected_at: string;
    last_used_at: string;
    never: string;
    everybody: string;
    revoke: string;
    revoke_description: string;
    empty_heading: string;
    empty_description: string;
}

const props = defineProps<{
    connections: Connection[];
    mayManageAll: boolean;
    everybody: boolean;
    connectorUrl: string;
    labels: Labels;
}>();

const page = usePage<SharedData>();
const status = computed(() => page.props.flash.status);

function revoke(connection: Connection): void {
    if (!window.confirm(props.labels.revoke_description)) {
        return;
    }

    router.delete(revokeRoute({ userId: connection.userId, clientId: connection.clientId }), { preserveScroll: true });
}

function toggleEverybody(): void {
    router.get(index(), props.everybody ? {} : { everybody: 1 }, { preserveState: true });
}
</script>

<template>
    <Head :title="labels.title" />
    <AppLayout>
        <h1 class="text-3xl font-semibold tracking-tight">{{ labels.title }}</h1>
        <p class="mt-2 text-muted-foreground">{{ labels.description }}</p>

        <p v-if="status" class="mt-4 text-sm text-green-700 dark:text-green-400" role="status">{{ status }}</p>

        <label v-if="mayManageAll" class="mt-6 flex items-center gap-2 text-sm">
            <input type="checkbox" :checked="everybody" @change="toggleEverybody" />
            {{ labels.everybody }}
        </label>

        <div v-if="connections.length === 0" class="mt-6 rounded-lg border p-6">
            <h2 class="font-medium">{{ labels.empty_heading }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">{{ labels.empty_description.replace(':url', connectorUrl) }}</p>
        </div>

        <table v-else class="mt-6 w-full text-left text-sm">
            <thead>
                <tr class="border-b text-muted-foreground">
                    <th class="py-2 pr-4 font-medium">{{ labels.client }}</th>
                    <th v-if="everybody" class="py-2 pr-4 font-medium">{{ labels.user }}</th>
                    <th class="py-2 pr-4 font-medium">{{ labels.scopes }}</th>
                    <th class="py-2 pr-4 font-medium">{{ labels.connected_at }}</th>
                    <th class="py-2 pr-4 font-medium">{{ labels.last_used_at }}</th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="connection in connections" :key="connection.key" class="border-b">
                    <td class="py-2 pr-4 font-medium">{{ connection.clientName }}</td>
                    <td v-if="everybody" class="py-2 pr-4">{{ connection.userName }}</td>
                    <td class="py-2 pr-4">{{ connection.scopes.join(', ') }}</td>
                    <td class="py-2 pr-4">{{ connection.connectedAt }}</td>
                    <td class="py-2 pr-4">{{ connection.lastUsedAt ?? labels.never }}</td>
                    <td class="py-2 text-right">
                        <AppButton variant="destructive" size="sm" type="button" @click="revoke(connection)">{{ labels.revoke }}</AppButton>
                    </td>
                </tr>
            </tbody>
        </table>

        <p class="mt-6 text-sm">
            <Link :href="account()" class="underline underline-offset-4">&larr; {{ page.props.auth.user?.name }}</Link>
        </p>
    </AppLayout>
</template>
