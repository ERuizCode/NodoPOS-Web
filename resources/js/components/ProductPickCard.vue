<script setup lang="ts">
import { Minus, Plus } from '@lucide/vue';
import ProductImage from '@/components/ProductImage.vue';
import { Button } from '@/components/ui/button';
import { formatQuantity } from '@/lib/quantity';

// Same look as the POS cards: tap to add, a badge with what is already in the list, and -/+.
withDefaults(
    defineProps<{
        name: string;
        imageUrl: string | null;
        count: number;
        // Screen reader text for the card; defaults to "Add: <name>".
        label?: string;
        // Products with variants open a picker instead, so they get no -/+.
        controls?: boolean;
    }>(),
    { label: undefined, controls: true },
);

defineEmits<{
    add: [];
    decrease: [];
}>();
</script>

<template>
    <div
        class="relative flex flex-col overflow-hidden rounded-md border"
        :class="{ 'ring-2 ring-primary': count > 0 }"
    >
        <button
            type="button"
            class="flex flex-1 flex-col text-left transition-colors outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
            :aria-label="label ?? `${$t('common.add')}: ${name}`"
            @click="$emit('add')"
        >
            <div class="aspect-square w-full overflow-hidden">
                <ProductImage :src="imageUrl" :alt="name" />
            </div>
            <div class="min-w-0 space-y-1 p-2 text-xs">
                <div class="line-clamp-2 min-h-8 leading-4 font-medium">
                    {{ name }}
                </div>
                <slot />
            </div>
        </button>
        <span
            v-if="count > 0"
            class="pointer-events-none absolute top-1 right-1 min-w-6 rounded-full bg-primary px-1.5 text-center text-xs leading-6 font-semibold text-primary-foreground"
            aria-hidden="true"
        >
            {{ formatQuantity(count) }}
        </span>
        <div v-if="controls" class="flex items-center justify-between border-t">
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                :disabled="count === 0"
                :aria-label="`${$t('common.decrease')}: ${name}`"
                @click="$emit('decrease')"
            >
                <Minus class="size-4" />
            </Button>
            <span class="text-sm font-medium tabular-nums">
                {{ formatQuantity(count) }}
            </span>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                :aria-label="`${$t('common.increase')}: ${name}`"
                @click="$emit('add')"
            >
                <Plus class="size-4" />
            </Button>
        </div>
    </div>
</template>
