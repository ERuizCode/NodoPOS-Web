<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import PosController from '@/actions/App/Http/Controllers/PosController';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import RegisterSessionController from '@/actions/App/Http/Controllers/RegisterSessionController';
import ReportController from '@/actions/App/Http/Controllers/ReportController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import BarChart from '@/components/BarChart.vue';
import Heading from '@/components/Heading.vue';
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
import { formatCents } from '@/lib/money';
import { formatQuantity } from '@/lib/quantity';
import type {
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
    filters?: { store_id: string };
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

// Reka's Select does not accept empty values, so "all" stands for no filter.
const ALL = 'all';
const storeId = ref(props.filters?.store_id || ALL);

const storeLabel = computed(() => {
    const store = props.stores?.find((item) => item.id === storeId.value);

    return store ? `${store.code} - ${store.name}` : '';
});

// Only link when exactly one store is in scope (selected or the user's only one).
const lowStockStoreId = computed(() =>
    storeId.value !== ALL
        ? storeId.value
        : props.stores?.length === 1
          ? props.stores[0].id
          : null,
);

watch(storeId, () => {
    router.get(
        dashboard.url({
            query: { store_id: storeId.value === ALL ? '' : storeId.value },
        }),
        {},
        { preserveState: true, replace: true },
    );
});

const points = computed(() =>
    (props.stats?.chart ?? []).map((day) => {
        const label = new Date(`${day.date}T00:00:00`).toLocaleDateString(
            locale.value,
            { day: 'numeric', month: 'numeric' },
        );

        return {
            label,
            value: day.total_cents,
            display: money(day.total_cents),
        };
    }),
);

const hasSales = computed(() =>
    (props.stats?.chart ?? []).some((day) => day.tickets > 0),
);
</script>

<template>
    <Head :title="$t('nav.dashboard')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <template v-if="stats">
            <div
                class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
            >
                <Heading :title="$t('nav.dashboard')" />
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
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <Card class="gap-2">
                    <CardHeader>
                        <CardTitle class="text-sm font-medium">{{
                            $t('dashboard.sales_today')
                        }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p class="text-2xl font-semibold break-words">
                            {{ money(stats.today.total_cents) }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ $t('dashboard.cancelled') }}:
                            {{ stats.today.cancelled_count }} ({{
                                money(stats.today.cancelled_cents)
                            }})
                        </p>
                    </CardContent>
                </Card>
                <Card class="gap-2">
                    <CardHeader>
                        <CardTitle class="text-sm font-medium">{{
                            $t('dashboard.tickets')
                        }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p class="text-2xl font-semibold">
                            {{ stats.today.tickets }}
                        </p>
                    </CardContent>
                </Card>
                <Card class="gap-2">
                    <CardHeader>
                        <CardTitle class="text-sm font-medium">{{
                            $t('dashboard.average_ticket')
                        }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p class="text-2xl font-semibold break-words">
                            {{ money(stats.today.average_cents) }}
                        </p>
                    </CardContent>
                </Card>
                <Card class="gap-2">
                    <CardHeader>
                        <CardTitle class="text-sm font-medium">{{
                            $t('dashboard.open_registers')
                        }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p class="text-2xl font-semibold">
                            {{ stats.open_registers }}
                        </p>
                    </CardContent>
                </Card>
                <Card v-if="stats.low_stock !== null" class="gap-2">
                    <CardHeader>
                        <CardTitle class="text-sm font-medium">{{
                            $t('dashboard.low_stock')
                        }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Link
                            v-if="lowStockStoreId !== null"
                            :href="
                                InventoryController.index({
                                    query: {
                                        low_only: 1,
                                        store_id: lowStockStoreId,
                                    },
                                })
                            "
                            class="text-2xl font-semibold underline-offset-4 hover:underline"
                            >{{ stats.low_stock }}</Link
                        >
                        <p v-else class="text-2xl font-semibold">
                            {{ stats.low_stock }}
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('dashboard.last_30_days') }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="!hasSales"
                        class="pb-2 text-sm text-muted-foreground"
                    >
                        {{ $t('dashboard.no_sales') }}
                    </p>
                    <BarChart
                        :points="points"
                        :title="$t('dashboard.last_30_days')"
                    />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ $t('dashboard.top_products') }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p
                        v-if="stats.top_products.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('dashboard.no_sales') }}
                    </p>
                    <ol v-else class="divide-y">
                        <li
                            v-for="(product, index) in stats.top_products"
                            :key="index"
                            class="flex items-center justify-between gap-4 py-2 text-sm"
                        >
                            <span class="min-w-0 break-words">
                                <span class="font-medium">{{
                                    product.name
                                }}</span>
                                <span class="block text-muted-foreground"
                                    >{{ formatQuantity(product.quantity)
                                    }}{{
                                        product.unit
                                            ? ` ${trans(`units.${product.unit}`)}`
                                            : ''
                                    }}</span
                                >
                            </span>
                            <span class="font-semibold">{{
                                money(product.amount_cents)
                            }}</span>
                        </li>
                    </ol>
                </CardContent>
            </Card>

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
