<script setup lang="ts">
import { CircleCheck, Printer } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useFormatCents } from '@/lib/money';
import { printReceipt } from '@/lib/receipt';
import type { LastSale } from '@/types';

const props = defineProps<{
    lastSale: LastSale | null;
    receiptPrint: 'ask' | 'always' | 'never';
}>();

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{ newSale: [] }>();

const format = useFormatCents();

// The dialog focuses its first button (Print); Enter must start the next sale instead.
const newSaleButton = ref<InstanceType<typeof Button> | null>(null);

const focusNewSale = (event: Event) => {
    event.preventDefault();
    (newSaleButton.value?.$el as HTMLElement | undefined)?.focus();
};

const onDoneKey = (event: KeyboardEvent) => {
    if (
        (event.key === 'p' || event.key === 'P') &&
        props.lastSale &&
        props.receiptPrint !== 'never'
    ) {
        event.preventDefault();
        printReceipt(props.lastSale.id);
    }
};
</script>

<template>
    <Dialog
        v-model:open="open"
        @update:open="(value) => !value && emit('newSale')"
    >
        <DialogContent
            v-if="lastSale"
            class="text-center sm:max-w-sm"
            @keydown="onDoneKey"
            @open-auto-focus="focusNewSale"
        >
            <DialogHeader class="items-center sm:text-center">
                <CircleCheck
                    class="size-10 text-green-600 dark:text-green-400"
                    aria-hidden="true"
                />
                <DialogTitle>{{
                    $t('pos.sale_done', {
                        receipt: lastSale.receipt_number,
                    })
                }}</DialogTitle>
                <DialogDescription>
                    {{ $t('pos.total') }}:
                    {{ format(lastSale.total_cents) }}
                </DialogDescription>
            </DialogHeader>
            <div>
                <div class="text-sm text-muted-foreground">
                    {{ $t('pos.change') }}
                </div>
                <div class="text-5xl font-semibold tabular-nums">
                    {{ format(lastSale.change_cents) }}
                </div>
            </div>
            <div class="grid gap-2">
                <Button
                    v-if="receiptPrint !== 'never'"
                    type="button"
                    variant="outline"
                    aria-keyshortcuts="P"
                    @click="printReceipt(lastSale.id)"
                >
                    <Printer aria-hidden="true" />
                    {{
                        receiptPrint === 'always'
                            ? $t('pos.reprint')
                            : $t('pos.print')
                    }}
                    <kbd class="ml-1 text-xs text-muted-foreground">P</kbd>
                </Button>
                <Button
                    ref="newSaleButton"
                    type="button"
                    size="lg"
                    aria-keyshortcuts="Enter"
                    @click="emit('newSale')"
                >
                    {{ $t('pos.new_sale') }}
                    <kbd class="ml-1 text-xs opacity-80">Enter</kbd>
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
