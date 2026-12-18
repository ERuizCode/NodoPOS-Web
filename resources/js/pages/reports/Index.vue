<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import ReportController from '@/actions/App/Http/Controllers/ReportController';
import Heading from '@/components/Heading.vue';
import MobileFilters from '@/components/MobileFilters.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/date';
import { formatCents } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import type {
    ReportData,
    ReportFilters,
    ReportKey,
    ReportStore,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'reports.title', href: ReportController.index() },
        ],
    },
});

type Cell = string | number | null;
type Row = Record<string, Cell>;
type Column = {
    key: string;
    label: string;
    right?: boolean;
    cell: (row: Row) => string;
    total?: (totals: Record<string, number>) => string;
    tone?: (row: Row) => string;
};

const props = defineProps<{
    report: ReportKey;
    filters: ReportFilters;
    stores: ReportStore[];
    data: ReportData<Row>;
    canExport: boolean;
}>();

const page = usePage();
const locale = computed(() => page.props.locale);

const money = (cents: Cell) => formatCents(Number(cents), locale.value);
const num = (value: Cell) => String(value ?? '');
const day = (value: Cell) =>
    new Date(`${value}T00:00:00`).toLocaleDateString(locale.value);
const dateTime = (value: Cell) =>
    formatDateTime(String(value), locale.value, page.props.timezone);
const percent = (bp: Cell) => `${(Number(bp) / 100).toFixed(2)}%`;
const moneyTotal = (key: string) => (totals: Record<string, number>) =>
    formatCents(totals[key] ?? 0, locale.value);
const cents = (key: string, label: string): Column => ({
    key,
    label,
    right: true,
    cell: (row) => money(row[key]),
    total: moneyTotal(key),
});
const counter = (key: string, label: string): Column => ({
    key,
    label,
    right: true,
    cell: (row) => num(row[key]),
    total: (totals) => String(totals[key] ?? 0),
});

const columnSets: Record<ReportKey, Column[]> = {
    sales_by_day: [
        { key: 'date', label: 'reports.date', cell: (row) => day(row.date) },
        counter('tickets', 'reports.tickets'),
        cents('subtotal_cents', 'reports.subtotal'),
        cents('discount_cents', 'reports.discount'),
        cents('tax_cents', 'reports.tax'),
        cents('total_cents', 'reports.total'),
        counter('cancelled_count', 'reports.cancelled'),
        cents('cancelled_cents', 'reports.cancelled_amount'),
        counter('returns_count', 'reports.returns_count'),
        cents('returns_cents', 'reports.returns_amount'),
        cents('net_cents', 'reports.net'),
    ],
    by_store_cashier: [
        {
            key: 'store',
            label: 'reports.store',
            cell: (row) => `${row.store_code} - ${row.store_name}`,
        },
        {
            key: 'cashier',
            label: 'reports.cashier',
            cell: (row) => num(row.cashier),
        },
        counter('tickets', 'reports.tickets'),
        cents('total_cents', 'reports.total'),
        cents('average_cents', 'reports.average'),
        cents('cash_cents', 'reports.cash'),
        cents('card_cents', 'reports.card'),
        cents('transfer_cents', 'reports.transfer'),
        cents('credit_cents', 'reports.credit'),
        cents('returns_cents', 'reports.returns_amount'),
    ],
    by_product: [
        { key: 'name', label: 'reports.product', cell: (row) => num(row.name) },
        {
            key: 'quantity',
            label: 'reports.quantity',
            right: true,
            cell: (row) =>
                `${formatQuantity(Number(row.quantity))}${row.unit ? ` ${trans(`units.${row.unit}`)}` : ''}`,
        },
        cents('amount_cents', 'reports.amount'),
        {
            key: 'share_bp',
            label: 'reports.share',
            right: true,
            cell: (row) => percent(row.share_bp),
            total: (totals) => percent(totals.share_bp ?? 0),
        },
    ],
    closings: [
        {
            key: 'closed_at',
            label: 'reports.closed_at',
            cell: (row) => dateTime(row.closed_at),
        },
        {
            key: 'register',
            label: 'reports.register',
            cell: (row) => `${row.store_code} / ${row.register_code}`,
        },
        {
            key: 'cashier',
            label: 'reports.cashier',
            cell: (row) => num(row.cashier),
        },
        cents('opening_float_cents', 'reports.opening_float'),
        cents('expected_cash_cents', 'reports.expected'),
        cents('counted_cash_cents', 'reports.counted'),
        {
            ...cents('difference_cents', 'reports.difference'),
            tone: (row) =>
                Number(row.difference_cents) < 0
                    ? 'text-red-600 dark:text-red-400'
                    : Number(row.difference_cents) > 0
                      ? 'text-green-600 dark:text-green-400'
                      : '',
        },
        cents('sales_total_cents', 'reports.sales_total'),
        cents('cash_total_cents', 'reports.cash'),
        cents('card_total_cents', 'reports.card'),
        cents('transfer_total_cents', 'reports.transfer'),
        cents('cash_in_cents', 'reports.cash_in'),
        cents('cash_out_cents', 'reports.cash_out'),
        cents('refunds_cents', 'reports.refunds'),
        cents('credit_payments_cents', 'reports.credit_payments'),
        { key: 'notes', label: 'reports.notes', cell: (row) => num(row.notes) },
    ],
};

const columns = computed(() => columnSets[props.report]);
const hasTotals = computed(() => props.data.rows.length > 0);

// Reka's Select does not accept empty values, so "all" stands for no filter.
const ALL = 'all';
const REPORTS: ReportKey[] = [
    'sales_by_day',
    'by_store_cashier',
    'by_product',
    'closings',
];

const report = ref<string>(props.filters.report);
const from = ref(props.filters.from);
const to = ref(props.filters.to);
const storeId = ref(props.filters.store_id || ALL);

const storeLabel = computed(() => {
    const store = props.stores.find((item) => item.id === storeId.value);

    return store ? `${store.code} - ${store.name}` : '';
});

watch([report, from, to, storeId], () => {
    router.get(
        ReportController.index.url({
            query: {
                report: report.value,
                from: from.value,
                to: to.value,
                store_id: storeId.value === ALL ? '' : storeId.value,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
});

// The server clamps the range; show what it actually used.
watch(
    () => props.filters,
    (filters) => {
        from.value = filters.from;
        to.value = filters.to;
    },
);

const exportUrl = (format: 'xlsx' | 'pdf') =>
    ReportController.export.url(
        { report: props.report },
        {
            query: {
                format,
                from: from.value,
                to: to.value,
                store_id: storeId.value === ALL ? '' : storeId.value,
            },
        },
    );

const rowKey = (row: Row, index: number) =>
    String(row.id ?? row.product_id ?? row.date ?? index);
</script>

<template>
    <Head :title="$t('reports.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <Heading :title="$t('reports.title')" />

        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <Select v-model="report">
                <SelectTrigger
                    class="w-full"
                    :aria-label="$t('reports.report')"
                >
                    <SelectValue>{{ $t(`reports.${report}`) }}</SelectValue>
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="key in REPORTS"
                        :key="key"
                        :value="key"
                        >{{ $t(`reports.${key}`) }}</SelectItem
                    >
                </SelectContent>
            </Select>
            <MobileFilters>
                <Input
                    v-model="from"
                    type="date"
                    :aria-label="$t('reports.from')"
                />
                <Input
                    v-model="to"
                    type="date"
                    :aria-label="$t('reports.to')"
                />
                <Select v-model="storeId">
                    <SelectTrigger
                        class="w-full"
                        :aria-label="$t('reports.store')"
                    >
                        <SelectValue>{{
                            storeLabel || $t('reports.all_stores')
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">{{
                            $t('reports.all_stores')
                        }}</SelectItem>
                        <SelectItem
                            v-for="store in stores"
                            :key="store.id"
                            :value="store.id"
                        >
                            {{ store.code }} - {{ store.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </MobileFilters>
        </div>

        <div v-if="canExport" class="flex flex-wrap gap-2">
            <Button as-child variant="outline" size="sm">
                <a :href="exportUrl('xlsx')" download>{{
                    $t('reports.export_excel')
                }}</a>
            </Button>
            <Button as-child variant="outline" size="sm">
                <a :href="exportUrl('pdf')" download>{{
                    $t('reports.export_pdf')
                }}</a>
            </Button>
        </div>

        <!-- Phones: cards. -->
        <div class="space-y-2 md:hidden">
            <p
                v-if="data.rows.length === 0"
                class="rounded-md border p-6 text-center text-sm text-muted-foreground"
            >
                {{ $t('reports.no_data') }}
            </p>
            <Card v-for="(row, index) in data.rows" :key="rowKey(row, index)">
                <CardContent class="space-y-1">
                    <div
                        v-for="column in columns"
                        :key="column.key"
                        class="flex justify-between gap-4 text-sm"
                    >
                        <span class="text-muted-foreground">{{
                            $t(column.label)
                        }}</span>
                        <span
                            class="text-right font-medium break-words"
                            :class="column.tone?.(row)"
                            >{{ column.cell(row) }}</span
                        >
                    </div>
                </CardContent>
            </Card>
            <Card v-if="hasTotals">
                <CardContent class="space-y-1">
                    <p class="text-sm font-semibold">
                        {{ $t('reports.totals') }}
                    </p>
                    <template v-for="column in columns" :key="column.key">
                        <div
                            v-if="column.total"
                            class="flex justify-between gap-4 text-sm"
                        >
                            <span class="text-muted-foreground">{{
                                $t(column.label)
                            }}</span>
                            <span class="font-semibold">{{
                                column.total(data.totals)
                            }}</span>
                        </div>
                    </template>
                </CardContent>
            </Card>
        </div>

        <!-- Tablets and desktops: table. -->
        <div class="hidden rounded-md border md:block">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead
                            v-for="column in columns"
                            :key="column.key"
                            :class="{ 'text-right': column.right }"
                            >{{ $t(column.label) }}</TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="(row, index) in data.rows"
                        :key="rowKey(row, index)"
                    >
                        <TableCell
                            v-for="column in columns"
                            :key="column.key"
                            :class="[
                                { 'text-right': column.right },
                                column.tone?.(row),
                            ]"
                            >{{ column.cell(row) }}</TableCell
                        >
                    </TableRow>
                    <TableEmpty
                        v-if="data.rows.length === 0"
                        :colspan="columns.length"
                    >
                        {{ $t('reports.no_data') }}
                    </TableEmpty>
                    <TableRow v-if="hasTotals" class="bg-muted/50">
                        <TableCell
                            v-for="(column, index) in columns"
                            :key="column.key"
                            class="font-semibold"
                            :class="{ 'text-right': column.right }"
                            >{{
                                column.total
                                    ? column.total(data.totals)
                                    : index === 0
                                      ? $t('reports.totals')
                                      : ''
                            }}</TableCell
                        >
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </div>
</template>
