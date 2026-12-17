<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatCents } from '@/lib/money';
import type { SaleDetail } from '@/types';

const props = defineProps<{
    sale: SaleDetail;
    canPrint: boolean;
    canCancel: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'sales.title', href: SaleController.index() }],
    },
});

const page = usePage();

const format = (cents: number) => formatCents(cents, page.props.locale);
const formatDate = (value: string) =>
    new Date(value).toLocaleString(page.props.locale);

// Quantities travel in thousandths.
const quantity = (thousandths: number) => String(thousandths / 1000);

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
                        {{ $t('sales.print_receipt') }}
                    </a>
                </Button>
                <Dialog v-if="canCancel" v-model:open="dialogOpen">
                    <DialogTrigger as-child>
                        <Button variant="destructive">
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
                        <div class="grid gap-2">
                            <Label for="reason">{{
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
                                {{ $t('sales.cancel_sale') }}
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
                                {{ quantity(item.quantity) }}
                                {{ item.unit ? $t(`units.${item.unit}`) : '' }}
                                × {{ format(item.unit_price_cents) }}
                                <template v-if="item.discount_cents > 0">
                                    · {{ $t('sales.discount') }}: -{{
                                        format(item.discount_cents)
                                    }}
                                </template>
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
    </div>
</template>
