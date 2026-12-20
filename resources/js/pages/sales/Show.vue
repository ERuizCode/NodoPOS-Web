<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Ban, Printer, Undo2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import QuantityInput from '@/components/QuantityInput.vue';
import { useFormatDate } from '@/composables/useFormatDate';
import { useFormatCents } from '@/lib/money';
import { formatQuantity, toThousandths } from '@/lib/quantity';
import { statusIcon } from '@/lib/status';
import type { SaleDetail, SaleReturn } from '@/types';

const props = defineProps<{
    sale: SaleDetail;
    returns: SaleReturn[];
    canPrint: boolean;
    canCancel: boolean;
    canReturn: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'sales.title', href: SaleController.index() }],
    },
});

const format = useFormatCents();
const formatDate = useFormatDate();

const reason = ref('');
const errors = ref<Record<string, string>>({});
const processing = ref(false);
const dialogOpen = ref(false);

const cancelSale = () => {
    router.post(
        SaleController.cancel.url(props.sale.id),
        { reason: reason.value },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onSuccess: () => {
                dialogOpen.value = false;
                reason.value = '';
                errors.value = {};
            },
        },
    );
};

const returnOpen = ref(false);
const returnReason = ref('');
const returnQuantities = ref<Record<string, string>>({});
const returnErrors = ref<Record<string, string>>({});
const returnProcessing = ref(false);
const submittedItems = ref<string[]>([]);

const requestedQuantity = (itemId: string) =>
    toThousandths(returnQuantities.value[itemId] ?? '') || 0;

const refundCents = computed(() =>
    props.sale.items.reduce((sum, item) => {
        const quantity = requestedQuantity(item.id);

        // Over the maximum the server rejects the line, so it adds nothing to the preview.
        if (quantity <= 0 || quantity > item.returnable_quantity) {
            return sum;
        }

        // Same rule as SaleReturnService: returning the rest refunds the exact remainder.
        return (
            sum +
            (quantity === item.returnable_quantity
                ? item.returnable_cents
                : Math.round(
                      (item.line_total_cents * quantity) / item.quantity,
                  ))
        );
    }, 0),
);

const stepFor = (unit: string | null) =>
    unit === 'kg' || unit === 'g' ? '0.001' : unit ? '1' : 'any';

const quantityError = (itemId: string) => {
    const index = submittedItems.value.indexOf(itemId);

    return index === -1
        ? undefined
        : returnErrors.value[`items.${index}.quantity`];
};

const returnSale = () => {
    const items = props.sale.items
        .filter((item) => requestedQuantity(item.id) > 0)
        .map((item) => ({
            sale_item_id: item.id,
            quantity: returnQuantities.value[item.id] ?? '',
        }));

    submittedItems.value = items.map((item) => item.sale_item_id);

    router.post(
        SaleController.storeReturn.url(props.sale.id),
        { reason: returnReason.value, items },
        {
            preserveScroll: true,
            onStart: () => (returnProcessing.value = true),
            onFinish: () => (returnProcessing.value = false),
            onError: (bag) => (returnErrors.value = bag),
            onSuccess: () => {
                returnOpen.value = false;
                returnReason.value = '';
                returnQuantities.value = {};
                returnErrors.value = {};
            },
        },
    );
};
</script>

<template>
    <Head :title="`${$t('sales.receipt')} ${sale.receipt_number}`" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
                <Heading :title="sale.receipt_number" />
                <Badge
                    :variant="
                        sale.status === 'cancelled'
                            ? 'destructive'
                            : 'secondary'
                    "
                >
                    <component
                        :is="statusIcon(sale.status)"
                        v-if="statusIcon(sale.status)"
                        aria-hidden="true"
                    />
                    {{ $t(`sales.statuses.${sale.status}`) }}
                </Badge>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="SaleController.index()">{{
                        $t('sales.back')
                    }}</Link>
                </Button>
                <Button v-if="canPrint" variant="outline" as-child>
                    <a
                        :href="SaleController.receipt.url(sale.id)"
                        target="_blank"
                        rel="noopener"
                    >
                        <Printer aria-hidden="true" />
                        {{ $t('sales.print_receipt') }}
                    </a>
                </Button>
                <Dialog v-if="canCancel" v-model:open="dialogOpen">
                    <DialogTrigger as-child>
                        <Button variant="destructive">
                            <Ban aria-hidden="true" />
                            {{ $t('sales.cancel_sale') }}
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{{
                                $t('sales.cancel_sale')
                            }}</DialogTitle>
                            <DialogDescription>
                                {{ $t('sales.confirm_cancel') }}
                            </DialogDescription>
                        </DialogHeader>
                        <RequiredNote />
                        <div class="grid gap-2">
                            <Label for="reason" required>{{
                                $t('sales.cancel_reason')
                            }}</Label>
                            <Textarea
                                id="reason"
                                v-model="reason"
                                maxlength="500"
                                required
                            />
                            <InputError :message="errors.reason" />
                        </div>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button type="button" variant="secondary">
                                    {{ $t('common.cancel') }}
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                variant="destructive"
                                :disabled="processing"
                                @click="cancelSale"
                            >
                                <Ban aria-hidden="true" />
                                {{ $t('sales.cancel_sale') }}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
                <Dialog v-if="canReturn" v-model:open="returnOpen">
                    <DialogTrigger as-child>
                        <Button variant="outline">
                            <Undo2 aria-hidden="true" />
                            {{ $t('sale_returns.action') }}
                        </Button>
                    </DialogTrigger>
                    <DialogContent class="max-h-[90vh] overflow-y-auto">
                        <DialogHeader>
                            <DialogTitle>{{
                                $t('sale_returns.action')
                            }}</DialogTitle>
                            <DialogDescription>
                                {{ $t('sales.confirm_return') }}
                            </DialogDescription>
                        </DialogHeader>
                        <RequiredNote />
                        <div class="grid gap-4">
                            <div
                                v-for="item in sale.items.filter(
                                    (row) => row.returnable_quantity > 0,
                                )"
                                :key="item.id"
                                class="grid gap-1"
                            >
                                <Label :for="`return-${item.id}`">{{
                                    item.name
                                }}</Label>
                                <p class="text-xs text-muted-foreground">
                                    {{
                                        $t('sale_returns.max', {
                                            quantity: formatQuantity(
                                                item.returnable_quantity,
                                            ),
                                        })
                                    }}
                                </p>
                                <QuantityInput
                                    :id="`return-${item.id}`"
                                    v-model="returnQuantities[item.id]"
                                    :max="item.returnable_quantity / 1000"
                                    :step="stepFor(item.unit)"
                                    :label="item.name"
                                />
                                <InputError
                                    :message="
                                        requestedQuantity(item.id) >
                                        item.returnable_quantity
                                            ? $t('sale_returns.too_many')
                                            : quantityError(item.id)
                                    "
                                />
                            </div>
                            <InputError :message="returnErrors.items" />
                            <div class="grid gap-2">
                                <Label for="return-reason" required>{{
                                    $t('sale_returns.reason')
                                }}</Label>
                                <Textarea
                                    id="return-reason"
                                    v-model="returnReason"
                                    maxlength="500"
                                    required
                                />
                                <InputError :message="returnErrors.reason" />
                            </div>
                            <p class="text-sm">
                                {{ $t('sale_returns.refund') }}:
                                <span class="font-semibold">{{
                                    format(refundCents)
                                }}</span>
                            </p>
                        </div>
                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button type="button" variant="secondary">
                                    {{ $t('common.cancel') }}
                                </Button>
                            </DialogClose>
                            <Button
                                type="button"
                                :disabled="returnProcessing"
                                @click="returnSale"
                            >
                                {{ $t('sale_returns.action') }}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </div>

        <Card>
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ $t('sales.detail') }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('sales.date') }}
                        </dt>
                        <dd class="font-medium">
                            {{ formatDate(sale.sold_at) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('sales.store') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ sale.store }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('sales.register') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ sale.register }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('sales.cashier') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ sale.cashier }}
                        </dd>
                    </div>
                    <div v-if="sale.customer">
                        <dt class="text-muted-foreground">
                            {{ $t('sales.customer') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ sale.customer }}
                        </dd>
                    </div>
                    <div v-if="sale.discount_authorized_by">
                        <dt class="text-muted-foreground">
                            {{ $t('sales.discount_authorized_by') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ sale.discount_authorized_by }}
                        </dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <Card v-if="sale.status === 'cancelled'" class="border-destructive">
            <CardContent class="pt-6">
                <dl class="grid gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('sales.cancelled_by') }}
                        </dt>
                        <dd class="font-medium">{{ sale.cancelled_by }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('sales.cancelled_at') }}
                        </dt>
                        <dd class="font-medium">
                            {{
                                sale.cancelled_at
                                    ? formatDate(sale.cancelled_at)
                                    : ''
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('sales.cancel_reason') }}
                        </dt>
                        <dd class="font-medium break-words">
                            {{ sale.cancellation_reason }}
                        </dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ $t('sales.items') }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <ul class="divide-y text-sm">
                    <li
                        v-for="item in sale.items"
                        :key="item.id"
                        class="flex items-start justify-between gap-3 py-2"
                    >
                        <div class="min-w-0">
                            <div class="font-medium break-words">
                                {{ item.name }}
                            </div>
                            <div class="text-xs text-muted-foreground">
                                {{ formatQuantity(item.quantity) }}
                                {{ item.unit ? $t(`units.${item.unit}`) : '' }}
                                × {{ format(item.unit_price_cents) }}
                                <template v-if="item.discount_cents > 0">
                                    · {{ $t('sales.discount') }}: -{{
                                        format(item.discount_cents)
                                    }}
                                </template>
                            </div>
                            <div
                                v-if="item.returned_quantity > 0"
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    $t('sale_returns.returned_qty', {
                                        quantity: `${formatQuantity(item.returned_quantity)}${item.unit ? ` ${$t(`units.${item.unit}`)}` : ''}`,
                                    })
                                }}
                            </div>
                        </div>
                        <span class="shrink-0 font-semibold">{{
                            format(item.line_total_cents)
                        }}</span>
                    </li>
                </ul>
                <dl class="mt-3 grid gap-1 border-t pt-3 text-sm">
                    <div class="flex justify-between">
                        <dt>{{ $t('sales.subtotal') }}</dt>
                        <dd>{{ format(sale.subtotal_cents) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>{{ $t('sales.discount') }}</dt>
                        <dd>-{{ format(sale.discount_cents) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt>{{ $t('sales.tax') }}</dt>
                        <dd>{{ format(sale.tax_cents) }}</dd>
                    </div>
                    <div class="flex justify-between text-xl font-semibold">
                        <dt>{{ $t('sales.total') }}</dt>
                        <dd>{{ format(sale.total_cents) }}</dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <Card v-if="sale.payments.length > 0">
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ $t('sales.payments') }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <ul class="divide-y text-sm">
                    <li
                        v-for="payment in sale.payments"
                        :key="payment.id"
                        class="flex flex-wrap items-start justify-between gap-2 py-2"
                    >
                        <div class="min-w-0">
                            <div class="font-medium">
                                {{ $t(`payment_methods.${payment.method}`) }}
                            </div>
                            <div
                                v-if="payment.tendered_cents !== null"
                                class="text-xs text-muted-foreground"
                            >
                                {{ $t('sales.tendered') }}:
                                {{ format(payment.tendered_cents) }} ·
                                {{ $t('sales.change') }}:
                                {{ format(payment.change_cents) }}
                            </div>
                            <div
                                v-if="payment.reference"
                                class="text-xs break-all text-muted-foreground"
                            >
                                {{ $t('sales.reference') }}:
                                {{ payment.reference }}
                            </div>
                        </div>
                        <span class="font-semibold">{{
                            format(payment.amount_cents)
                        }}</span>
                    </li>
                </ul>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ $t('sale_returns.title') }}
                </CardTitle>
            </CardHeader>
            <CardContent>
                <p
                    v-if="returns.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('sale_returns.no_returns') }}
                </p>
                <ul v-else class="divide-y text-sm">
                    <li
                        v-for="saleReturn in returns"
                        :key="saleReturn.id"
                        class="flex flex-wrap items-start justify-between gap-2 py-2"
                    >
                        <div class="min-w-0">
                            <div class="font-medium">
                                {{ formatDate(saleReturn.returned_at) }} ·
                                {{ saleReturn.user }}
                            </div>
                            <div
                                class="text-xs break-words text-muted-foreground"
                            >
                                {{ saleReturn.reason }}
                            </div>
                            <ul class="mt-1 text-xs text-muted-foreground">
                                <li
                                    v-for="(line, index) in saleReturn.items"
                                    :key="index"
                                >
                                    {{ line.name }} ×
                                    {{ formatQuantity(line.quantity) }} ·
                                    {{ format(line.total_cents) }}
                                </li>
                            </ul>
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <span class="font-semibold">{{
                                format(saleReturn.total_cents)
                            }}</span>
                            <span
                                v-if="saleReturn.credit_cents > 0"
                                class="text-xs text-muted-foreground"
                            >
                                {{ $t('sale_returns.credit_refund') }}:
                                {{ format(saleReturn.credit_cents) }}
                            </span>
                            <Button
                                v-if="saleReturn.can_print"
                                variant="outline"
                                size="sm"
                                as-child
                            >
                                <a
                                    :href="saleReturn.receipt_url"
                                    target="_blank"
                                    rel="noopener"
                                >
                                    {{ $t('sale_returns.receipt') }}
                                </a>
                            </Button>
                        </div>
                    </li>
                </ul>
            </CardContent>
        </Card>
    </div>
</template>
