<script setup lang="ts">
import { Minus, Plus } from '@lucide/vue';
import { computed, useAttrs } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

// class goes on the group; id, aria-label, required and the rest on the field.
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        min?: number;
        max?: number;
        step?: string;
        /** What is counted, for the buttons' names, e.g. the product name. */
        label?: string;
    }>(),
    { min: 0, max: undefined, step: undefined, label: undefined },
);

const model = defineModel<string | number>({ default: '' });

const attrs = useAttrs();
const fieldAttrs = computed(() => {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    const { class: _class, ...rest } = attrs;

    return rest;
});

const current = computed(() => Number(model.value) || 0);

// The buttons step by whole units; decimals for bulk units are typed.
const change = (direction: 1 | -1) => {
    const next = Math.round((current.value + direction) * 1000) / 1000;
    model.value = String(
        Math.min(props.max ?? Infinity, Math.max(props.min, next)),
    );
};

const name = (key: string) => (props.label ? `${key}: ${props.label}` : key);
</script>

<template>
    <div class="flex items-center" :class="attrs.class">
        <Button
            type="button"
            variant="outline"
            size="icon"
            class="shrink-0 rounded-r-none"
            :aria-label="name($t('common.decrease'))"
            :disabled="current <= min"
            @click="change(-1)"
        >
            <Minus class="size-4" aria-hidden="true" />
        </Button>
        <Input
            v-bind="fieldAttrs"
            v-model="model"
            type="number"
            inputmode="decimal"
            :min="min"
            :max="max"
            :step="step"
            class="min-w-16 flex-1 rounded-none border-x-0 text-center tabular-nums"
        />
        <Button
            type="button"
            variant="outline"
            size="icon"
            class="shrink-0 rounded-l-none"
            :aria-label="name($t('common.increase'))"
            :disabled="max !== undefined && current >= max"
            @click="change(1)"
        >
            <Plus class="size-4" aria-hidden="true" />
        </Button>
    </div>
</template>
