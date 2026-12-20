<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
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
    SaleFilterOption,
    SaleFilters,
    SaleRegisterOption,
    SaleRow,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'sales.title', href: SaleController.index() }],
    },
});

const props = defineProps<{
    sales: Paginated<SaleRow>;
    filters: SaleFilters;
    stores: SaleFilterOption[];
    registers: SaleRegisterOption[];
    canCancel: boolean;
}>();

const format = useFormatCents();
const formatDate = useFormatDate();

const date = ref(props.filters.date);
const storeId = ref(props.filters.store_id || ALL);
const registerId = ref(props.filters.register_id || ALL);
const status = ref(props.filters.status || ALL);
const search = ref(props.filters.search);

const visibleRegisters = computed(() =>
    props.registers.filter(
        (register) =>
            storeId.value === ALL || register.store_id === storeId.value,
    ),
);

const optionLabel = (
    options: SaleFilterOption[],
    value: string,
    fallback: string,
) => options.find((option) => option.id === value)?.label ?? fallback;

const visit = useDebounceFn(() => {
    router.get(
        SaleController.index.url({
            query: {
                date: date.value,
                store_id: fromSelect(storeId.value),
                register_id: fromSelect(registerId.value),
                status: fromSelect(status.value),
                search: search.value,
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch([date, storeId, registerId, status, search], () => visit());

// A register of another store is no longer a valid filter.
watch(storeId, () => {
    if (
        registerId.value !== ALL &&
        !visibleRegisters.value.some(
            (register) => register.id === registerId.value,
        )
    ) {
        registerId.value = ALL;
    }
});
</script>

<template>
    <Head :title="$t('sales.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <Heading :title="$t('sales.title')" />

        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
            <MobileFilters>
                <Input
                    v-model="date"
                    type="date"
                    :aria-label="$t('sales.date')"
                />
                <Select v-model="storeId">
                    <SelectTrigger
                        class="w-full"
                        :aria-label="$t('sales.store')"
                    >
                        <SelectValue>{{
                            optionLabel(stores, storeId, $t('sales.all_stores'))
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">{{
                            $t('sales.all_stores')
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
                <Select v-model="registerId">
                    <SelectTrigger
                        class="w-full"
                        :aria-label="$t('sales.register')"
                    >
                        <SelectValue>{{
                            optionLabel(
                                visibleRegisters,
                                registerId,
                                $t('sales.all_registers'),
                            )
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">{{
                            $t('sales.all_registers')
                        }}</SelectItem>
                        <SelectItem
                            v-for="register in visibleRegisters"
                            :key="register.id"
                            :value="register.id"
                        >
                            {{ register.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <Select v-model="status">
                    <SelectTrigger
                        class="w-full"
                        :aria-label="$t('sales.status')"
                    >
                        <SelectValue>{{
                            status === ALL
                                ? $t('sales.all_statuses')
                                : $t(`sales.statuses.${status}`)
                        }}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="ALL">{{
                            $t('sales.all_statuses')
                        }}</SelectItem>
                        <SelectItem value="completed">{{
                            $t('sales.statuses.completed')
                        }}</SelectItem>
                        <SelectItem value="cancelled">{{
                            $t('sales.statuses.cancelled')
                        }}</SelectItem>
                    </SelectContent>
                </Select>
            </MobileFilters>
            <Input
                v-model="search"
                type="search"
                autocomplete="off"
                :aria-label="$t('sales.search_receipt')"
                :placeholder="$t('sales.search_receipt')"
            />
        </div>

        <!-- Phones: cards. -->
        <div class="space-y-2 md:hidden">
            <p
                v-if="sales.data.length === 0"
                class="rounded-md border p-6 text-center text-sm text-muted-foreground"
            >
                {{ $t('sales.no_sales') }}
            </p>
            <Card v-for="sale in sales.data" :key="sale.id">
                <CardContent class="space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <span class="font-medium break-all">{{
                            sale.receipt_number
                        }}</span>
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
                    <p class="text-xs text-muted-foreground">
                        {{ formatDate(sale.sold_at) }} · {{ sale.store }} ·
                        {{ sale.register }} · {{ sale.cashier }}
                    </p>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-lg font-semibold">{{
                            format(sale.total_cents)
                        }}</span>
                        <Button variant="outline" size="sm" as-child>
                            <Link
                                :href="SaleController.show(sale.id)"
                                :aria-label="`${$t('sales.view')}: ${sale.receipt_number}`"
                            >
                                <Eye aria-hidden="true" />
                                {{ $t('sales.view') }}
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
                        <TableHead>{{ $t('sales.receipt') }}</TableHead>
                        <TableHead>{{ $t('sales.date') }}</TableHead>
                        <TableHead>{{ $t('sales.store') }}</TableHead>
                        <TableHead>{{ $t('sales.register') }}</TableHead>
                        <TableHead>{{ $t('sales.cashier') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('sales.total')
                        }}</TableHead>
                        <TableHead>{{ $t('sales.status') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="sale in sales.data" :key="sale.id">
                        <TableCell class="font-medium">{{
                            sale.receipt_number
                        }}</TableCell>
                        <TableCell>{{ formatDate(sale.sold_at) }}</TableCell>
                        <TableCell>{{ sale.store }}</TableCell>
                        <TableCell>{{ sale.register }}</TableCell>
                        <TableCell>{{ sale.cashier }}</TableCell>
                        <TableCell class="text-right">{{
                            format(sale.total_cents)
                        }}</TableCell>
                        <TableCell>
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
                        </TableCell>
                        <TableCell class="text-right">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="SaleController.show(sale.id)"
                                    :aria-label="`${$t('sales.view')}: ${sale.receipt_number}`"
                                >
                                    <Eye aria-hidden="true" />
                                    {{ $t('sales.view') }}
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="sales.data.length === 0" :colspan="8">
                        {{ $t('sales.no_sales') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="sales.links" />
    </div>
</template>
