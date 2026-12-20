<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Banknote, Calculator, Receipt, TrendingUp } from '@lucide/vue';
import { trans } from 'laravel-vue-i18n';
import type { Component } from 'vue';
import { computed, ref, watch } from 'vue';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import PosController from '@/actions/App/Http/Controllers/PosController';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import ReportController from '@/actions/App/Http/Controllers/ReportController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import BarChart from '@/components/BarChart.vue';
import Heading from '@/components/Heading.vue';
import ShareBars from '@/components/ShareBars.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { ALL, fromSelect } from '@/lib/filters';
import { formatCents } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import type {
    DashboardAlert,
    DashboardPeriod,
    DashboardShortcut,
    DashboardStats,
    NavItem,
    ReportStore,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'nav.dashboard',
                href: dashboard(),
            },
        ],
    },
});

const props = defineProps<{
    stats: DashboardStats | null;
    shortcuts: DashboardShortcut[];
    stores?: ReportStore[];
    filters?: { store_id: string; period: DashboardPeriod };
}>();

const page = usePage();
const locale = computed(() => page.props.locale);
const userName = computed(() => page.props.auth.user.name);

const money = (cents: number) => formatCents(cents, locale.value);

const links: Record<
    DashboardShortcut,
    { title: string; href: NavItem['href'] }
> = {
    pos: { title: 'pos.title', href: PosController.index() },
    register: {
        title: 'register_sessions.title',
        href: RegisterSessionController.show(),
    },
    sales: { title: 'sales.title', href: SaleController.index() },
    inventory: { title: 'inventory.title', href: InventoryController.index() },
    purchases: { title: 'purchases.title', href: PurchaseController.index() },
};

const periods: DashboardPeriod[] = ['today', '7d', '30d', 'month'];
const storeId = ref(props.filters?.store_id || ALL);
const period = ref<DashboardPeriod>(props.filters?.period ?? 'today');

const storeLabel = computed(() => {
    const store = props.stores?.find((item) => item.id === storeId.value);

    return store ? `${store.code} - ${store.name}` : '';
});

watch([storeId, period], () => {
    router.get(
        dashboard.url({
            query: {
                store_id: fromSelect(storeId.value),
                period: period.value,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
});

type ChangeKind = 'up' | 'down' | 'same' | 'no_previous' | 'none';
type Change = { kind: ChangeKind; percent: number };

type KpiCard = {
    key: 'sales' | 'tickets' | 'average' | 'profit';
    title: string;
    icon: Component;
    value: string;
    change: Change;
};

const change = (current: number, previous: number): Change => {
    if (previous === 0) {
        // A loss against a zero period has no meaningful percent: show nothing.
        return current > 0
            ? { kind: 'no_previous', percent: 0 }
            : { kind: 'none', percent: 0 };
    }

    if (current === previous) {
        return { kind: 'same', percent: 0 };
    }

    return {
        kind: current > previous ? 'up' : 'down',
        percent: Math.round(Math.abs(((current - previous) / previous) * 100)),
    };
};

const kpiCards = computed<KpiCard[]>(() => {
    if (!props.stats) {
        return [];
    }

    const { kpis, previous } = props.stats;

    return [
        {
            key: 'sales' as const,
            title: 'dashboard.sales',
            icon: Banknote,
            value: money(kpis.total_cents),
            change: change(kpis.total_cents, previous.total_cents),
        },
        {
            key: 'tickets' as const,
            title: 'dashboard.tickets',
            icon: Receipt,
            value: String(kpis.tickets),
            change: change(kpis.tickets, previous.tickets),
        },
        {
            key: 'average' as const,
            title: 'dashboard.average_ticket',
            icon: Calculator,
            value: money(kpis.average_cents),
            change: change(kpis.average_cents, previous.average_cents),
        },
        {
            key: 'profit' as const,
            title: 'dashboard.profit',
            icon: TrendingUp,
            value: money(kpis.profit_cents),
            change: change(kpis.profit_cents, previous.profit_cents),
        },
    ];
});

const vsKey = computed(() => {
    switch (period.value) {
        case '7d':
            return 'dashboard.vs_previous_7d';
        case '30d':
            return 'dashboard.vs_previous_30d';
        case 'month':
            return 'dashboard.vs_previous_month';
        default:
            return 'dashboard.vs_yesterday';
    }
});

const chartTitle = computed(() =>
    props.stats?.chart.mode === 'hour'
        ? 'dashboard.chart_by_hour'
        : 'dashboard.chart_by_day',
);

const points = computed(() => {
    const chart = props.stats?.chart;

    if (!chart) {
        return [];
    }

    if (chart.mode === 'hour') {
        return chart.points.map((point) => ({
            label: String(point.hour),
            value: point.total_cents,
            display: money(point.total_cents),
        }));
    }

    return chart.points.map((day) => {
        const label = new Date(`${day.date}T00:00:00`).toLocaleDateString(
            locale.value,
            { day: 'numeric', month: 'numeric' },
        );

        return {
            label,
            value: day.total_cents,
            display: money(day.total_cents),
        };
    });
});

const hasSales = computed(() =>
    (props.stats?.chart.points ?? []).some((point) => point.tickets > 0),
);

const paymentMethodRows = computed(() => {
    const rows = props.stats?.payment_methods ?? [];
    const total = rows.reduce((sum, row) => sum + row.amount_cents, 0);

    return rows.map((row) => ({
        label: trans(`payment_methods.${row.method}`),
        value: row.amount_cents,
        display: money(row.amount_cents),
        detail:
            total > 0
                ? `${Math.round((row.amount_cents / total) * 100)}%`
                : undefined,
    }));
});

const topProductRows = computed(() =>
    (props.stats?.top_products ?? []).map((product) => ({
        label: product.name,
        value: product.amount_cents,
        display: money(product.amount_cents),
        detail: `${formatQuantity(product.quantity)}${
            product.unit ? ` ${trans(`units.${product.unit}`)}` : ''
        }`,
    })),
);

const categoryRows = computed(() =>
    (props.stats?.categories ?? []).map((category) => ({
        label: category.name ?? trans('dashboard.no_category'),
        value: category.amount_cents,
        display: money(category.amount_cents),
    })),
);

const alertDot: Record<DashboardAlert['type'], string> = {
    low_stock: 'bg-amber-500',
    register_open_long: 'bg-destructive',
    transfers_to_receive: 'bg-primary',
    customer_credit: 'bg-purple-500',
};

type AlertRow = {
    type: DashboardAlert['type'];
    textKey: string;
    params: Record<string, string>;
    action: { href: string; labelKey: string } | null;
};

const alertRows = computed<AlertRow[]>(() => {
    if (!props.stats) {
        return [];
    }

    return props.stats.alerts.map((alert): AlertRow => {
        switch (alert.type) {
            case 'low_stock':
                return {
                    type: alert.type,
                    textKey: 'dashboard.alert_low_stock',
                    params: { count: alert.count.toString() },
                    action: alert.store_id
                        ? {
                              href: InventoryController.index({
                                  query: {
                                      low_only: 1,
                                      store_id: alert.store_id,
                                  },
                              }).url,
                              labelKey: 'dashboard.view',
                          }
                        : null,
                };
            case 'register_open_long':
                return {
                    type: alert.type,
                    textKey: 'dashboard.alert_register_open',
                    params: {
                        register: alert.register,
                        hours: alert.hours.toString(),
                        user: alert.user,
                    },
                    action: alert.can_close
                        ? {
                              href: RegisterSessionController.closeView({
                                  opening: alert.opening_id,
                              }).url,
                              labelKey: 'dashboard.close',
                          }
                        : null,
                };
            case 'transfers_to_receive':
                return {
                    type: alert.type,
                    textKey: 'dashboard.alert_transfers',
                    params: { count: alert.count.toString() },
                    action: {
                        href: StockTransferController.index().url,
                        labelKey: 'dashboard.receive',
                    },
                };
            case 'customer_credit':
                return {
                    type: alert.type,
                    textKey: 'dashboard.alert_credit',
                    params: {
                        count: alert.count.toString(),
                        amount: money(alert.amount_cents),
                    },
                    action: alert.can_view
                        ? {
                              href: CustomerController.index().url,
                              labelKey: 'dashboard.view',
                          }
                        : null,
                };
        }
    });
});
</script>

<template>
    <Head :title="$t('nav.dashboard')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <template v-if="stats">
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <Heading :title="$t('nav.dashboard')" />
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <Select v-model="storeId">
                        <SelectTrigger
                            class="w-full sm:w-64"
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
                    <div
                        class="flex shrink-0 rounded-md border"
                        role="group"
                        :aria-label="$t('dashboard.period')"
                    >
                        <Button
                            v-for="option in periods"
                            :key="option"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="rounded-none first:rounded-l-md last:rounded-r-md"
                            :class="{ 'bg-muted': period === option }"
                            :aria-pressed="period === option"
                            @click="period = option"
                        >
                            {{ $t(`dashboard.period_${option}`) }}
                        </Button>
                    </div>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card v-for="card in kpiCards" :key="card.key" class="gap-2">
                    <CardHeader>
                        <CardTitle
                            class="flex items-center gap-2 text-sm font-medium"
                        >
                            <component
                                :is="card.icon"
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {{ $t(card.title) }}
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-1">
                        <p class="text-2xl font-semibold break-words">
                            {{ card.value }}
                        </p>
                        <p
                            v-if="card.key === 'sales'"
                            class="text-xs text-muted-foreground"
                        >
                            {{ $t('dashboard.cancelled') }}:
                            {{ stats.kpis.cancelled_count }} ({{
                                money(stats.kpis.cancelled_cents)
                            }})
                        </p>
                        <p
                            v-if="
                                card.key === 'profit' &&
                                stats.kpis.missing_cost_products > 0
                            "
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                $t('dashboard.missing_cost', {
                                    count: stats.kpis.missing_cost_products.toString(),
                                })
                            }}
                        </p>
                        <p
                            v-if="card.change.kind !== 'none'"
                            class="flex flex-wrap items-baseline gap-1 text-xs"
                        >
                            <template v-if="card.change.kind === 'up'">
                                <span
                                    class="font-medium text-green-700 dark:text-green-400"
                                >
                                    <span aria-hidden="true"
                                        >▲ {{ card.change.percent }}%</span
                                    >
                                    <span class="sr-only">{{
                                        $t('dashboard.change_up', {
                                            percent:
                                                card.change.percent.toString(),
                                        })
                                    }}</span>
                                </span>
                            </template>
                            <template v-else-if="card.change.kind === 'down'">
                                <span class="font-medium text-destructive">
                                    <span aria-hidden="true"
                                        >▼ {{ card.change.percent }}%</span
                                    >
                                    <span class="sr-only">{{
                                        $t('dashboard.change_down', {
                                            percent:
                                                card.change.percent.toString(),
                                        })
                                    }}</span>
                                </span>
                            </template>
                            <template v-else-if="card.change.kind === 'same'">
                                <span class="text-muted-foreground">=</span>
                            </template>
                            <span
                                v-if="card.change.kind === 'no_previous'"
                                class="text-muted-foreground"
                            >
                                {{ $t('dashboard.no_previous') }}
                            </span>
                            <span v-else class="text-muted-foreground">{{
                                $t(vsKey)
                            }}</span>
                        </p>
                    </CardContent>
                </Card>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <Card class="lg:col-span-2">
                    <CardHeader>
                        <CardTitle>{{ $t(chartTitle) }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p
                            v-if="!hasSales"
                            class="pb-2 text-sm text-muted-foreground"
                        >
                            {{ $t('dashboard.no_sales') }}
                        </p>
                        <BarChart :points="points" :title="$t(chartTitle)" />
                    </CardContent>
                </Card>
                <ShareBars
                    :title="$t('dashboard.payment_methods')"
                    :rows="paymentMethodRows"
                    :empty="$t('dashboard.no_sales')"
                />
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <ShareBars
                    :title="$t('dashboard.top_products')"
                    :rows="topProductRows"
                    :empty="$t('dashboard.no_sales')"
                />
                <ShareBars
                    :title="$t('dashboard.by_category')"
                    :rows="categoryRows"
                    :empty="$t('dashboard.no_sales')"
                />
                <Card>
                    <CardHeader>
                        <CardTitle>{{ $t('dashboard.alerts') }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p
                            v-if="alertRows.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            {{ $t('dashboard.no_alerts') }}
                        </p>
                        <ul v-else class="divide-y">
                            <li
                                v-for="(row, index) in alertRows"
                                :key="index"
                                class="flex items-start justify-between gap-3 py-2 text-sm"
                            >
                                <span class="flex min-w-0 items-start gap-2">
                                    <span
                                        class="mt-1.5 size-2 shrink-0 rounded-full"
                                        :class="alertDot[row.type]"
                                        aria-hidden="true"
                                    />
                                    <span class="min-w-0 break-words">{{
                                        $t(row.textKey, row.params)
                                    }}</span>
                                </span>
                                <Link
                                    v-if="row.action"
                                    :href="row.action.href"
                                    class="shrink-0 text-primary underline-offset-4 hover:underline"
                                >
                                    {{ $t(row.action.labelKey) }}
                                </Link>
                            </li>
                        </ul>
                    </CardContent>
                </Card>
            </div>

            <div>
                <Button as-child variant="outline" size="sm">
                    <Link :href="ReportController.index()">{{
                        $t('dashboard.view_reports')
                    }}</Link>
                </Button>
            </div>
        </template>

        <Card v-else>
            <CardHeader>
                <CardTitle>{{
                    $t('dashboard.welcome', { name: userName })
                }}</CardTitle>
            </CardHeader>
            <CardContent class="space-y-3">
                <p
                    v-if="shortcuts.length > 0"
                    class="text-sm text-muted-foreground"
                >
                    {{ $t('dashboard.shortcuts') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="key in shortcuts"
                        :key="key"
                        as-child
                        variant="outline"
                    >
                        <Link :href="links[key].href">{{
                            $t(links[key].title)
                        }}</Link>
                    </Button>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
