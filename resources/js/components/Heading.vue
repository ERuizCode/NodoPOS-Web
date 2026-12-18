<script setup lang="ts">
import { inject } from 'vue';
import { SidebarTrigger } from '@/components/ui/sidebar';

type Props = {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
});

// Page titles carry the menu button; only the sidebar layout provides one.
const withMenuButton = inject('sidebar-layout', false);
</script>

<template>
    <header :class="variant === 'small' ? '' : 'mb-4 space-y-0.5 md:mb-8'">
        <div class="flex items-center gap-2">
            <SidebarTrigger
                v-if="withMenuButton && variant === 'default'"
                class="-ml-1"
            />
            <h2
                :class="
                    variant === 'small'
                        ? 'mb-0.5 text-base font-medium'
                        : 'text-xl font-semibold tracking-tight'
                "
            >
                {{ title }}
            </h2>
        </div>
        <p v-if="description" class="text-sm text-muted-foreground">
            {{ description }}
        </p>
    </header>
</template>
