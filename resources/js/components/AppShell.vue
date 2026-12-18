<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { SidebarProvider } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';

type Props = {
    variant?: AppVariant;
};

withDefaults(defineProps<Props>(), {
    variant: 'sidebar',
});

const page = usePage();
const isOpen = ref(page.props.sidebarOpen);

// Changing the Sidebar option in Appearance applies at once, not on the next page load.
watch(
    () => page.props.appearance.sidebar,
    (sidebar) => (isOpen.value = sidebar !== 'icons'),
);
</script>

<template>
    <div v-if="variant === 'header'" class="flex min-h-screen w-full flex-col">
        <slot />
    </div>
    <SidebarProvider v-else v-model:open="isOpen">
        <slot />
    </SidebarProvider>
</template>
