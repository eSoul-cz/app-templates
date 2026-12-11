<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

import { useTranslations } from '@/composables/useTranslations';
import { AppCard, AppLink, AppSkipLink } from '@/design-system';
import type { SharedData } from '@/payload/types';
import { login } from '@/routes';

const page = usePage<SharedData>();
const { t } = useTranslations();
</script>

<template>
    <AppSkipLink>{{ t('sign-in.layout.skip_to_content') }}</AppSkipLink>
    <div class="app-center" data-width="narrow">
        <div class="app-stack" data-gap="l">
            <AppLink :as="Link" :href="login().url">{{ page.props.name }}</AppLink>
            <AppCard id="main" as="main" tabindex="-1" variant="raised">
                <slot />
            </AppCard>
        </div>
    </div>
</template>
