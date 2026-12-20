<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Plus } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import Heading from '@/components/Heading.vue';
import MobileFilters from '@/components/MobileFilters.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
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
import { useFormatDate } from '@/composables/useFormatDate';
import { ALL, fromSelect } from '@/lib/filters';
import { useFormatCents } from '@/lib/money';
import { statusIcon } from '@/lib/status';
import type {
    Paginated,
    PurchaseFilters,
    PurchaseOption,
    PurchaseRow,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'purchases.title', href: PurchaseController.index() },
        ],
    },
});

const props = defineProps<{
    purchases: Paginated<PurchaseRow>;
    filters: PurchaseFilters;
    stores: PurchaseOption[];
    suppliers: PurchaseOption[];
}>();

const format = useFormatCents();
const formatDate = useFormatDate();

const storeId = ref(props.filters.store_id || ALL);
const supplierId = ref(props.filters.supplier_id || ALL);
const status = ref(props.filters.status || ALL);
const dateFrom = ref(props.filters.date_from);
const dateTo = ref(props.filters.date_to);
const search = ref(props.filters.search);

const optionLabel = (
    options: PurchaseOption[],
    value: string,
    fallback: string,
) => options.find((option) => option.id === value)?.label ?? fallback;

const visit = useDebounceFn(() => {
    router.get(
        PurchaseController.index.url({
            query: {
                store_id: fromSelect(storeId.value),
                supplier_id: fromSelect(supplierId.value),
                status: fromSelect(status.value),
                date_from: dateFrom.value,
                date_to: dateTo.value,
                search: search.value,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch([storeId, supplierId, status, dateFrom, dateTo, search], () => visit());
</script>

<template>
    <Head :title="$t('purchases.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Heading :title="$t('purchases.title')" />
            <Button as-child>
                <Link :href="PurchaseController.create()">
                    <Plus aria-hidden="true" />
                    {{ $t('purchases.new') }}
                </Link>
            </Button>
        </div>

        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            <MobileFilters>
                <Select v-model="storeId">
                    <SelectTrigger
                        class="w-full"
                        :aria-label="$t('purchases.store')"
                    >
                        <SelectValue>{{
                            optionLabel(
                                stores,
                                storeId,
                                $t('purchases.all_stores'),
                            )
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">{{
                            $t('purchases.all_stores')
                        }}</SelectItem>
                        <SelectItem
                            v-for="store in stores"
                            :key="store.id"
                            :value="store.id"
                        >
                            {{ store.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select v-model="supplierId">
                    <SelectTrigger
                        class="w-full"
                        :aria-label="$t('purchases.supplier')"
                    >
                        <SelectValue>{{
                            optionLabel(
                                suppliers,
                                supplierId,
                                $t('purchases.all_suppliers'),
                            )
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">{{
                            $t('purchases.all_suppliers')
                        }}</SelectItem>
                        <SelectItem
                            v-for="supplier in suppliers"
                            :key="supplier.id"
                            :value="supplier.id"
                        >
                            {{ supplier.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select v-model="status">
                    <SelectTrigger
                        class="w-full"
                        :aria-label="$t('purchases.status')"
                    >
                        <SelectValue>{{
                            status === ALL
                                ? $t('purchases.all_statuses')
                                : $t(`purchases.statuses.${status}`)
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">{{
                            $t('purchases.all_statuses')
                        }}</SelectItem>
                        <SelectItem value="recorded">{{
                            $t('purchases.statuses.recorded')
                        }}</SelectItem>
                        <SelectItem value="cancelled">{{
                            $t('purchases.statuses.cancelled')
                        }}</SelectItem>
                    </SelectContent>
                </Select>
                <Input
                    v-model="dateFrom"
                    type="date"
                    :aria-label="$t('purchases.date_from')"
                />
                <Input
                    v-model="dateTo"
                    type="date"
                    :aria-label="$t('purchases.date_to')"
                />
            </MobileFilters>
            <Input
                v-model="search"
                type="search"
                autocomplete="off"
                :aria-label="$t('purchases.search_invoice')"
                :placeholder="$t('purchases.search_invoice')"
            />
        </div>

        <!-- Phones: cards. -->
        <div class="space-y-2 md:hidden">
            <p
                v-if="purchases.data.length === 0"
                class="rounded-md border p-6 text-center text-sm text-muted-foreground"
            >
                {{ $t('purchases.no_purchases') }}
            </p>
            <Card v-for="purchase in purchases.data" :key="purchase.id">
                <CardContent class="space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <span class="font-medium break-words">{{
                            purchase.supplier ?? $t('purchases.no_supplier')
                        }}</span>
                        <Badge
                            :variant="
                                purchase.status === 'cancelled'
                                    ? 'destructive'
                                    : 'secondary'
                            "
                        >
                            <component
                                :is="statusIcon(purchase.status)"
                                v-if="statusIcon(purchase.status)"
                                aria-hidden="true"
                            />
                            {{ $t(`purchases.statuses.${purchase.status}`) }}
                        </Badge>
                    </div>
                    <p class="text-xs break-words text-muted-foreground">
                        {{ formatDate(purchase.purchased_at) }} ·
                        {{ purchase.store }}
                        <template v-if="purchase.invoice">
                            · {{ purchase.invoice }}
                        </template>
                        · {{ purchase.items_count }}
                        {{ $t('purchases.items') }}
                    </p>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-lg font-semibold">{{
                            format(purchase.total_cents)
                        }}</span>
                        <Button variant="outline" size="sm" as-child>
                            <Link
                                :href="PurchaseController.show(purchase.id)"
                                :aria-label="`${$t('purchases.view')}: ${formatDate(purchase.purchased_at)}`"
                            >
                                <Eye aria-hidden="true" />
                                {{ $t('purchases.view') }}
                            </Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Tablets and desktops: table. -->
        <div class="hidden rounded-md border md:block">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('purchases.date') }}</TableHead>
                        <TableHead>{{ $t('purchases.store') }}</TableHead>
                        <TableHead>{{ $t('purchases.supplier') }}</TableHead>
                        <TableHead>{{ $t('purchases.invoice') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('purchases.items_count')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('purchases.total')
                        }}</TableHead>
                        <TableHead>{{ $t('purchases.status') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="purchase in purchases.data"
                        :key="purchase.id"
                    >
                        <TableCell>{{
                            formatDate(purchase.purchased_at)
                        }}</TableCell>
                        <TableCell>{{ purchase.store }}</TableCell>
                        <TableCell>{{ purchase.supplier }}</TableCell>
                        <TableCell>{{ purchase.invoice }}</TableCell>
                        <TableCell class="text-right">{{
                            purchase.items_count
                        }}</TableCell>
                        <TableCell class="text-right">{{
                            format(purchase.total_cents)
                        }}</TableCell>
                        <TableCell>
                            <Badge
                                :variant="
                                    purchase.status === 'cancelled'
                                        ? 'destructive'
                                        : 'secondary'
                                "
                            >
                                <component
                                    :is="statusIcon(purchase.status)"
                                    v-if="statusIcon(purchase.status)"
                                    aria-hidden="true"
                                />
                                {{
                                    $t(`purchases.statuses.${purchase.status}`)
                                }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="PurchaseController.show(purchase.id)"
                                    :aria-label="`${$t('purchases.view')}: ${formatDate(purchase.purchased_at)}`"
                                >
                                    <Eye aria-hidden="true" />
                                    {{ $t('purchases.view') }}
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="purchases.data.length === 0" :colspan="8">
                        {{ $t('purchases.no_purchases') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="purchases.links" />
    </div>
</template>
