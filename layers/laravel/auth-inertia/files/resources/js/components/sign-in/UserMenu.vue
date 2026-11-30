<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { onClickOutside } from '@vueuse/core';
import { nextTick, ref, useId } from 'vue';

import { useTranslations } from '@/composables/useTranslations';
import type { AuthUser } from '@/payload/types';
import { logout } from '@/routes';
import passwordRoutes from '@/routes/password';

defineProps<{
    user: AuthUser;
}>();

const { t } = useTranslations();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const button = ref<HTMLButtonElement | null>(null);
const panelId = useId();

onClickOutside(root, () => {
    open.value = false;
});

async function closeAndFocusButton(): Promise<void> {
    open.value = false;
    await nextTick();
    button.value?.focus();
}

function signOut(): void {
    // Drops the cached pages of this user, so Back after the sign-out shows nothing of the application.
    router.flushAll();
    router.post(logout().url);
}
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="closeAndFocusButton">
        <button
            ref="button"
            type="button"
            :aria-expanded="open"
            :aria-controls="panelId"
            :aria-label="`${user.name} (${t('sign-in.layout.user_menu')})`"
            class="inline-flex h-10 items-center gap-2 rounded-md border border-border px-3 text-sm font-medium hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
            @click="open = !open"
        >
            {{ user.name }}
        </button>

        <div
            v-if="open"
            :id="panelId"
            class="absolute right-0 z-10 mt-2 w-64 rounded-md border border-border bg-popover p-2 text-popover-foreground shadow-md"
        >
            <p class="px-2 py-1.5 text-sm">
                <span class="block text-muted-foreground">{{ t('sign-in.layout.signed_in_as') }}</span>
                <span class="block font-medium break-all">{{ user.email }}</span>
            </p>
            <Link
                :href="passwordRoutes.edit()"
                class="block rounded-sm px-2 py-1.5 text-sm hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                @click="open = false"
            >
                {{ t('sign-in.layout.change_password') }}
            </Link>
            <!-- @esoul-slot user-menu -->
            <button
                type="button"
                class="block w-full rounded-sm px-2 py-1.5 text-left text-sm hover:bg-accent focus-visible:bg-accent focus-visible:outline-none"
                @click="signOut"
            >
                {{ t('sign-in.layout.sign_out') }}
            </button>
        </div>
    </div>
</template>
