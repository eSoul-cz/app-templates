<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';

import { useTranslations } from '@/composables/useTranslations';
import { AppMenu } from '@/design-system';
import type { AuthUser } from '@/payload/types';
import { logout } from '@/routes';
import passwordRoutes from '@/routes/password';

defineProps<{
    user: AuthUser;
}>();

const { t } = useTranslations();

function signOut(): void {
    // Drops the cached pages of this user, so Back after the sign-out shows nothing of the application.
    router.flushAll();
    router.post(logout().url);
}

// One entry per line, `run` is what choosing it does. An addon adds its entries at the slot, before the sign-out entry.
const entries = computed(() => [
    { id: 'password', label: t('sign-in.layout.change_password'), run: () => router.visit(passwordRoutes.edit()) },
    // @esoul-slot user-menu
    { id: 'sign-out', label: t('sign-in.layout.sign_out'), run: signOut },
]);

function choose(id: string): void {
    entries.value.find((entry) => entry.id === id)?.run();
}
</script>

<template>
    <AppMenu :label="user.name" align="end" :items="entries.map(({ id, label }) => ({ id, label }))" @select="choose" />
</template>
