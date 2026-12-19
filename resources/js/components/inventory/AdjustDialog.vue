<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import InputError from '@/components/InputError.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatQuantity, isWholeUnit, toThousandths } from '@/lib/quantity';
import type { AdjustTarget } from '@/types';

const props = defineProps<{
    storeId: string;
    product: AdjustTarget | null;
}>();

const open = defineModel<boolean>('open', { required: true });

const quantity = ref('');
const notes = ref('');
const errors = ref<Record<string, string>>({});
const processing = ref(false);

const unitStep = computed(() =>
    props.product && isWholeUnit(props.product.unit) ? '1' : '0.001',
);

const resulting = computed(() => {
    const delta = toThousandths(quantity.value);

    return props.product && Number.isFinite(delta)
        ? props.product.stock + delta
        : null;
});

// Every time the dialog opens it starts empty.
watch(open, (value) => {
    if (value) {
        quantity.value = '';
        notes.value = '';
        errors.value = {};
    }
});

const submit = () => {
    if (!props.product) {
        return;
    }

    router.post(
        InventoryController.adjust.url(),
        {
            store_id: props.storeId,
            product_id: props.product.id,
            quantity: quantity.value,
            notes: notes.value,
        },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onSuccess: () => (open.value = false),
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ $t('inventory.adjustment') }}</DialogTitle>
                <DialogDescription class="break-words">
                    {{ product?.name }}
                </DialogDescription>
            </DialogHeader>
            <form class="grid gap-4" @submit.prevent="submit">
                <RequiredNote />
                <p v-if="product" class="text-sm">
                    {{ $t('inventory.current_stock') }}:
                    <span class="font-medium">
                        {{ formatQuantity(product.stock) }}
                        {{ $t(`units.${product.unit}`) }}
                    </span>
                </p>
                <div class="grid gap-2">
                    <Label for="adjust-quantity" required>{{
                        $t('inventory.quantity')
                    }}</Label>
                    <Input
                        id="adjust-quantity"
                        v-model="quantity"
                        type="number"
                        inputmode="decimal"
                        :step="unitStep"
                        min="-999999"
                        max="999999"
                        required
                    />
                    <p class="text-xs text-muted-foreground">
                        {{ $t('inventory.quantity_help') }}
                    </p>
                    <InputError :message="errors.quantity" />
                </div>
                <p v-if="product && resulting !== null" class="text-sm">
                    {{ $t('inventory.resulting_stock') }}:
                    <span class="font-medium">
                        {{ formatQuantity(resulting) }}
                        {{ $t(`units.${product.unit}`) }}
                    </span>
                </p>
                <div class="grid gap-2">
                    <Label for="adjust-notes" required>{{
                        $t('inventory.notes')
                    }}</Label>
                    <Textarea
                        id="adjust-notes"
                        v-model="notes"
                        maxlength="500"
                        required
                    />
                    <InputError :message="errors.notes" />
                    <InputError :message="errors.store_id" />
                    <InputError :message="errors.product_id" />
                </div>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            {{ $t('common.cancel') }}
                        </Button>
                    </DialogClose>
                    <Button type="submit" :disabled="processing">
                        {{ $t('common.save') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
