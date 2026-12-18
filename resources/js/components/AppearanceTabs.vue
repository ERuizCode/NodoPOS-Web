<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Monitor, Moon, Sun } from '@lucide/vue';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import { useAppearance } from '@/composables/useAppearance';
import { useTabAccent } from '@/composables/useTabAccent';

const { appearance, updateAppearance } = useAppearance();
const tabAccent = useTabAccent();

const tabs = [
    { value: 'light', Icon: Sun, label: 'settings.appearance.light' },
    { value: 'dark', Icon: Moon, label: 'settings.appearance.dark' },
    { value: 'system', Icon: Monitor, label: 'settings.appearance.system' },
] as const;

// Applies the theme at once, then saves it on the user's account.
function choose(value: (typeof tabs)[number]['value']) {
    updateAppearance(value);
    router.patch(
        AppearanceController.update(),
        { theme: value },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div
        v-bind="tabAccent"
        class="inline-flex flex-wrap gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            @click="choose(value)"
            :class="[
                'flex items-center rounded-md px-3.5 py-1.5 transition-colors',
                appearance === value
                    ? 'bg-primary text-primary-foreground shadow-xs'
                    : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
            ]"
        >
            <component :is="Icon" class="-ml-1 h-4 w-4" />
            <span class="ml-1.5 text-sm">{{ $t(label) }}</span>
        </button>
    </div>
</template>
