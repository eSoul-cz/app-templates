<script setup lang="ts">
import { AppCenter, AppStack } from '@/design-system';
</script>

<template>
    <AppCenter as="main" width="narrow">
        <AppStack>
            <slot />
        </AppStack>
    </AppCenter>
</template>
