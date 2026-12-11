<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import UserMenu from '@/components/sign-in/UserMenu.vue';
import { useTranslations } from '@/composables/useTranslations';
import { AppLink, AppSkipLink } from '@/design-system';
import type { SharedData } from '@/payload/types';
import { dashboard } from '@/routes';

const page = usePage<SharedData>();
const { t } = useTranslations();
</script>

<template>
    <AppSkipLink>{{ t('sign-in.layout.skip_to_content') }}</AppSkipLink>
    <div class="app-stack" data-gap="l">
        <header>
            <div class="app-center" data-width="wide">
                <div class="app-cluster" data-justify="between">
                    <AppLink :as="Link" :href="dashboard().url">{{ page.props.name }}</AppLink>
                    <UserMenu v-if="page.props.auth.user" />
                </div>
            </div>
        </header>
        <main class="app-center" id="main" tabindex="-1" data-width="wide">
            <div class="app-stack">
                <slot />
            </div>
        </main>
    </div>
</template>
