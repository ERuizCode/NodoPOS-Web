<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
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
import QuantityInput from '@/components/QuantityInput.vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormatDate } from '@/composables/useFormatDate';
import { formatQuantity, isWholeUnit, toThousandths } from '@/lib/quantity';
import { statusIcon, statusVariant } from '@/lib/status';
import type { TransferDetail, TransferItem } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'transfers.title',
                href: StockTransferController.index(),
            },
        ],
    },
});

const props = defineProps<{
    transfer: TransferDetail;
    canReceive: boolean;
    canCancel: boolean;
}>();

const formatAt = useFormatDate();

const formatDate = (value: string | null) => (value ? formatAt(value) : '');

// Received quantities default to what was sent; the destination lowers what did not arrive.
const received = ref<Record<string, string>>({});

watch(
    () => props.transfer.items,
    (items) => {
        received.value = Object.fromEntries(
            items.map((item) => [item.id, formatQuantity(item.sent)]),
        );
    },
    { immediate: true },
);

const difference = (item: TransferItem) => {
    if (item.received !== null) {
        return item.received - item.sent;
    }

    const typed = received.value[item.id] ?? '';

    return typed === '' ? null : toThousandths(typed) - item.sent;
};

const errors = ref<Record<string, string>>({});
const processing = ref(false);
const cancelOpen = ref(false);

const options = {
    preserveScroll: true,
    onStart: () => (processing.value = true),
    onFinish: () => (processing.value = false),
    onError: (bag: Record<string, string>) => (errors.value = bag),
    onSuccess: () => {
        errors.value = {};
        cancelOpen.value = false;
    },
};

const receive = () =>
    router.post(
        StockTransferController.receive.url(props.transfer.id),
        {
            items: props.transfer.items.map((item) => ({
                id: item.id,
                received: received.value[item.id] ?? '',
            })),
        },
        options,
    );

const cancel = () =>
    router.post(
        StockTransferController.cancel.url(props.transfer.id),
        {},
        options,
    );
</script>

<template>
    <Head :title="$t('transfers.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <Heading :title="`${transfer.from} → ${transfer.to}`" />
            <div class="flex items-center gap-2">
                <Badge :variant="statusVariant(transfer.status)">
                    <component
                        :is="statusIcon(transfer.status)"
                        v-if="statusIcon(transfer.status)"
                        aria-hidden="true"
                    />
                    {{ $t(`transfers.status_${transfer.status}`) }}
                </Badge>
                <Button variant="outline" size="sm" as-child>
                    <Link :href="StockTransferController.index()">{{
                        $t('transfers.back')
                    }}</Link>
                </Button>
            </div>
        </div>

        <div class="grid gap-1 text-sm text-muted-foreground">
            <p>
                {{ $t('transfers.sent_by') }}: {{ transfer.user }} ·
                {{ formatDate(transfer.sent_at) }}
            </p>
            <p v-if="transfer.received_by">
                {{ $t('transfers.received_by') }}: {{ transfer.received_by }} ·
                {{ formatDate(transfer.received_at) }}
            </p>
            <p v-if="transfer.notes">{{ transfer.notes }}</p>
            <p v-if="canReceive">{{ $t('transfers.receive_help') }}</p>
        </div>

        <InputError :message="errors.transfer ?? errors.items" />

        <div class="overflow-x-auto rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('inventory.product') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('transfers.quantity_sent')
                        }}</TableHead>
                        <TableHead class="w-40">{{
                            $t('transfers.received')
                        }}</TableHead>
                        <TableHead class="text-right max-md:hidden">{{
                            $t('transfers.difference')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="(item, index) in transfer.items"
                        :key="item.id"
                    >
                        <TableCell class="font-medium">
                            {{ item.name }}
                            <div class="text-xs text-muted-foreground">
                                {{ item.code }}
                            </div>
                        </TableCell>
                        <TableCell class="text-right">
                            {{ formatQuantity(item.sent) }}
                            {{ $t(`units.${item.unit}`) }}
                        </TableCell>
                        <TableCell>
                            <QuantityInput
                                v-if="canReceive"
                                v-model="received[item.id]"
                                class="w-40"
                                :max="item.sent / 1000"
                                :step="isWholeUnit(item.unit) ? '1' : '0.001'"
                                :label="item.name"
                                :aria-label="`${$t('transfers.received')}: ${item.name}`"
                            />
                            <template v-else-if="item.received !== null">
                                {{ formatQuantity(item.received) }}
                                {{ $t(`units.${item.unit}`) }}
                            </template>
                            <InputError
                                :message="errors[`items.${index}.received`]"
                            />
                        </TableCell>
                        <TableCell
                            class="text-right font-medium max-md:hidden"
                            :class="{
                                'text-destructive': (difference(item) ?? 0) < 0,
                            }"
                        >
                            <template v-if="difference(item) !== null">
                                {{ formatQuantity(difference(item) ?? 0) }}
                            </template>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <div
            v-if="canReceive || canCancel"
            class="flex flex-wrap justify-end gap-2"
        >
            <Button
                v-if="canCancel"
                variant="outline"
                :disabled="processing"
                @click="cancelOpen = true"
            >
                {{ $t('transfers.cancel') }}
            </Button>
            <Button v-if="canReceive" :disabled="processing" @click="receive">
                {{ $t('transfers.receive') }}
            </Button>
        </div>

        <Dialog v-model:open="cancelOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ $t('transfers.cancel') }}</DialogTitle>
                    <DialogDescription>{{
                        $t('transfers.cancel_confirm')
                    }}</DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            {{ $t('common.close') }}
                        </Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        :disabled="processing"
                        @click="cancel"
                    >
                        {{ $t('transfers.cancel') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
