<script setup lang="ts">
import { AppButton } from '@/design-system';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineOptions({ inheritAttrs: false });

const props = defineProps<{
    clientName: string;
    appName: string;
    userName: string;
    query: string;
    scopes: { id: string; label: string }[];
    text: Record<string, string>;
}>();

const processing = ref(false);

// The original authorization query goes back with the decision and is validated again on the server.
function decide(decision: 'approve' | 'deny'): void {
    processing.value = true;
    router.post(`/oauth/authorize?${props.query}`, { decision }, { onFinish: () => (processing.value = false) });
}
</script>

<template>
    <Head :title="text.title" />
    <main class="mx-auto flex min-h-dvh max-w-md flex-col justify-center gap-4 p-8">
        <h1 class="text-2xl font-semibold tracking-tight">{{ text.title }}</h1>
        <p class="text-sm">{{ text.intro.replace('%s', clientName).replace('%s', appName) }}</p>
        <ul class="list-disc pl-5 text-sm">
            <li v-for="scope in scopes" :key="scope.id">{{ scope.label }}</li>
        </ul>
        <p class="text-xs text-muted-foreground">{{ text.signed_in_as.replace('%s', userName) }}</p>
        <div class="flex gap-3">
            <AppButton :disabled="processing" @click="decide('approve')">{{ text.allow }}</AppButton>
            <AppButton variant="outline" :disabled="processing" @click="decide('deny')">{{ text.deny }}</AppButton>
        </div>
    </main>
</template>
