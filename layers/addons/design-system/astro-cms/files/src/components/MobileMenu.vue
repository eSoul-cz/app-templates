<script setup lang="ts">
import { onMounted, ref } from 'vue';

import { AppButton } from './ui/vue';

export interface MenuLink {
    href: string;
    label: string;
}

withDefaults(defineProps<{ links: MenuLink[]; label?: string }>(), { label: 'Menu' });

const open = ref(false);
// Without JavaScript the list is part of the HTML and visible; once the island is hydrated it folds behind the button.
const hydrated = ref(false);
onMounted(() => {
    hydrated.value = true;
});
</script>

<template>
    <div class="app-stack" data-gap="xs" data-align="start">
        <AppButton variant="secondary" aria-controls="mobile-menu" :aria-expanded="open" @click="open = !open">
            {{ label }}
        </AppButton>
        <!-- The wrapper carries `hidden`: a layout primitive sets its own display, which would win over the attribute. -->
        <div id="mobile-menu" :hidden="hydrated && !open">
            <ul class="app-stack" data-gap="xs">
                <li v-for="link in links" :key="link.href">
                    <a :href="link.href">{{ link.label }}</a>
                </li>
            </ul>
        </div>
    </div>
</template>
