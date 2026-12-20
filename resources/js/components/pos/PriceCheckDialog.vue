<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useFormatCents } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import type { PosProduct } from '@/types';

defineProps<{
    results?: PosProduct[];
}>();

const open = defineModel<boolean>('open', { required: true });

const format = useFormatCents();

const priceCode = ref('');
// Results of an earlier check stay in the props: show them only after a check in this opening.
const priceChecked = ref(false);
// Each opening gets a number, so a late answer from an earlier one is ignored.
let priceOpening = 0;

watch(open, (value) => {
    if (value) {
        priceOpening++;
        priceCode.value = '';
        priceChecked.value = false;
    }
});

// The code stays selected so the next scan replaces it.
const runPriceCheck = (event: KeyboardEvent) => {
    const field = event.target as HTMLInputElement;
    const code = priceCode.value.trim();
    const opening = priceOpening;

    if (code !== '') {
        router.reload({
            only: ['priceCheck'],
            data: { price_check: code },
            onSuccess: () => {
                if (opening === priceOpening && open.value) {
                    priceChecked.value = true;
                    field.select();
                }
            },
        });
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{{ $t('pos.price_check') }}</DialogTitle>
                <DialogDescription>
                    {{ $t('pos.price_check_help') }}
                </DialogDescription>
            </DialogHeader>
            <Input
                v-model="priceCode"
                type="search"
                autocomplete="off"
                :aria-label="$t('pos.search_label')"
                :placeholder="$t('pos.search_placeholder')"
                @keydown.enter.prevent="runPriceCheck"
            />
            <ul
                v-if="priceChecked && results?.length"
                class="grid gap-2"
                aria-live="polite"
            >
                <li
                    v-for="product in results"
                    :key="product.id"
                    class="flex items-center justify-between gap-4 rounded-md border p-3"
                >
                    <span class="min-w-0">
                        <span class="block font-medium">{{
                            product.name
                        }}</span>
                        <span
                            class="text-sm"
                            :class="
                                product.stock <= 0
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ $t('pos.stock') }}:
                            {{ formatQuantity(product.stock) }}
                            · {{ $t(`units.${product.unit}`) }}
                        </span>
                    </span>
                    <span class="shrink-0 text-lg font-semibold">{{
                        format(product.price_cents)
                    }}</span>
                </li>
            </ul>
            <p
                v-else-if="priceChecked"
                class="text-sm text-muted-foreground"
                aria-live="polite"
            >
                {{ $t('pos.no_results') }}
            </p>
        </DialogContent>
    </Dialog>
</template>
