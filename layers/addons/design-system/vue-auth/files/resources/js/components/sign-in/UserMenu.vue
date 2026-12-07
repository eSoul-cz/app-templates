<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { useTranslations } from '@/composables/useTranslations';
import { AppMenu } from '@/design-system';
import type { SharedData } from '@/payload/types';
import { logout } from '@/routes';
import passwordRoutes from '@/routes/password';

const { t } = useTranslations();
// The menu is the signed-in user's. An addon's entry at the slot can depend on a shared prop, read from `page.props`.
const page = usePage<SharedData>();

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
    <AppMenu :label="page.props.auth.user?.name ?? ''" align="end" :items="entries.map(({ id, label }) => ({ id, label }))" @select="choose" />
</template>
