<script setup lang="ts">
import type { Component } from 'vue';
import Heading from '@/components/Heading.vue';
import { useTabAccent } from '@/composables/useTabAccent';

defineProps<{
    title: string;
    description?: string;
    value: string;
    options: readonly { value: string; label: string; Icon: Component }[];
}>();

defineEmits<{ select: [value: string] }>();

const tabAccent = useTabAccent();
</script>

<template>
    <div class="space-y-3">
        <Heading variant="small" :title="title" :description="description" />
        <div
            v-bind="tabAccent"
            class="inline-flex flex-wrap gap-1 rounded-lg bg-neutral-100 p-1 dark:bg-neutral-800"
        >
            <button
                v-for="option in options"
                :key="option.value"
                type="button"
                :aria-pressed="value === option.value"
                :class="[
                    'flex items-center rounded-md px-3.5 py-1.5 transition-colors',
                    value === option.value
                        ? 'bg-primary text-primary-foreground shadow-xs'
                        : 'text-neutral-500 hover:bg-neutral-200/60 hover:text-black dark:text-neutral-400 dark:hover:bg-neutral-700/60',
                ]"
                @click="$emit('select', option.value)"
            >
                <component :is="option.Icon" class="-ml-1 h-4 w-4" />
                <span class="ml-1.5 text-sm">{{ option.label }}</span>
            </button>
        </div>
    </div>
</template>
