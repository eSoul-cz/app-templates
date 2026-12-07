<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import UserMenu from '@/components/sign-in/UserMenu.vue';
import { useTranslations } from '@/composables/useTranslations';
import { AppCenter, AppCluster, AppLink, AppSkipLink, AppStack } from '@/design-system';
import type { SharedData } from '@/payload/types';
import { dashboard } from '@/routes';

const page = usePage<SharedData>();
const { t } = useTranslations();
</script>

<template>
    <AppSkipLink>{{ t('sign-in.layout.skip_to_content') }}</AppSkipLink>
    <AppStack gap="l">
        <header>
            <AppCenter width="wide">
                <AppCluster justify="between">
                    <AppLink :as="Link" :href="dashboard().url">{{ page.props.name }}</AppLink>
                    <UserMenu v-if="page.props.auth.user" :user="page.props.auth.user" />
                </AppCluster>
            </AppCenter>
        </header>
        <AppCenter id="main" as="main" tabindex="-1" width="wide">
            <AppStack>
                <slot />
            </AppStack>
        </AppCenter>
    </AppStack>
</template>
