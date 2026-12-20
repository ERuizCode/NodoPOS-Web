<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { ref, watch } from 'vue';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import Heading from '@/components/Heading.vue';
import MobileFilters from '@/components/MobileFilters.vue';
import AdjustDialog from '@/components/inventory/AdjustDialog.vue';
import Pagination from '@/components/Pagination.vue';
import ProductImage from '@/components/ProductImage.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ALL, fromSelect } from '@/lib/filters';
import { formatQuantity } from '@/lib/quantity';
import type {
    AdjustTarget,
    InventoryCategory,
    InventoryFilters,
    InventoryOption,
    InventoryRow,
    Paginated,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'inventory.title', href: InventoryController.index() },
        ],
    },
});

const props = defineProps<{
    products: Paginated<InventoryRow>;
    filters: InventoryFilters;
    stores: InventoryOption[];
    categories: InventoryCategory[];
    canAdjust: boolean;
    canRecordPurchase: boolean;
}>();

const storeId = ref(props.filters.store_id);
const categoryId = ref(props.filters.category_id || ALL);
const search = ref(props.filters.search);
const lowOnly = ref(props.filters.low_only);

const visit = useDebounceFn(() => {
    router.get(
        InventoryController.index.url({
            query: {
                store_id: storeId.value,
                category_id: fromSelect(categoryId.value),
                search: search.value,
                low_only: lowOnly.value ? 1 : '',
            },
        }),
        {},
        { preserveState: true, replace: true },
    );
}, 300);

watch([storeId, categoryId, search, lowOnly], () => visit());

const storeLabel = () =>
    props.stores.find((store) => store.id === storeId.value)?.label ?? '';
const categoryLabel = () =>
    props.categories.find((category) => category.id === categoryId.value)
        ?.name ?? '';

const adjustOpen = ref(false);
const target = ref<AdjustTarget | null>(null);

const adjust = (product: InventoryRow) => {
    target.value = {
        id: product.id,
        name: product.name,
        unit: product.unit,
        stock: product.stock,
    };
    adjustOpen.value = true;
};

const movementsHref = (product: InventoryRow) =>
    InventoryController.movements(product.id, {
        query: { store_id: storeId.value },
    });
</script>

<template>
    <Head :title="$t('inventory.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Heading :title="$t('inventory.title')" />
            <Button v-if="canRecordPurchase" variant="outline" as-child>
                <Link :href="PurchaseController.create()">
                    <Plus aria-hidden="true" />
                    {{ $t('purchases.new') }}
                </Link>
            </Button>
        </div>

        <p
            v-if="stores.length === 0"
            class="rounded-md border p-6 text-center text-sm text-muted-foreground"
        >
            {{ $t('inventory.no_stores') }}
        </p>

        <template v-else>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <MobileFilters>
                    <Select v-model="storeId">
                        <SelectTrigger
                            class="w-full"
                            :aria-label="$t('inventory.store')"
                        >
                            <SelectValue>{{ storeLabel() }}</SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="store in stores"
                                :key="store.id"
                                :value="store.id"
                            >
                                {{ store.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <Select v-model="categoryId">
                        <SelectTrigger
                            class="w-full"
                            :aria-label="$t('inventory.category')"
                        >
                            <SelectValue>{{
                                categoryId === ALL
                                    ? $t('inventory.all_categories')
                                    : categoryLabel()
                            }}</SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL">{{
                                $t('inventory.all_categories')
                            }}</SelectItem>
                            <SelectItem
                                v-for="category in categories"
                                :key="category.id"
                                :value="category.id"
                            >
                                {{ category.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </MobileFilters>
                <Input
                    v-model="search"
                    type="search"
                    autocomplete="off"
                    :aria-label="$t('inventory.search')"
                    :placeholder="$t('inventory.search')"
                />
                <div class="flex items-center gap-2">
                    <Switch id="low-only" v-model="lowOnly" />
                    <Label for="low-only">{{ $t('inventory.low_only') }}</Label>
                </div>
            </div>

            <!-- Phones: cards. -->
            <div class="space-y-2 md:hidden">
                <p
                    v-if="products.data.length === 0"
                    class="rounded-md border p-6 text-center text-sm text-muted-foreground"
                >
                    {{ $t('inventory.no_products') }}
                </p>
                <Card v-for="product in products.data" :key="product.id">
                    <CardContent class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-2">
                                <div
                                    class="size-10 shrink-0 overflow-hidden rounded-md"
                                >
                                    <ProductImage
                                        :src="product.image_url"
                                        alt=""
                                    />
                                </div>
                                <span class="font-medium break-words">{{
                                    product.name
                                }}</span>
                            </div>
                            <Badge v-if="product.low" variant="destructive">
                                {{ $t('inventory.low') }}
                            </Badge>
                        </div>
                        <p class="text-xs break-all text-muted-foreground">
                            {{
                                [product.barcode, product.sku]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </p>
                        <p class="text-lg font-semibold">
                            {{ formatQuantity(product.stock) }}
                            {{ $t(`units.${product.unit}`) }}
                            <span
                                v-if="product.min_stock > 0"
                                class="text-xs font-normal text-muted-foreground"
                            >
                                · {{ $t('inventory.min_stock') }}:
                                {{ formatQuantity(product.min_stock) }}
                            </span>
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" as-child>
                                <Link
                                    :href="movementsHref(product)"
                                    :aria-label="`${$t('inventory.movements')}: ${product.name}`"
                                >
                                    {{ $t('inventory.movements') }}
                                </Link>
                            </Button>
                            <Button
                                v-if="canAdjust"
                                variant="outline"
                                size="sm"
                                :aria-label="`${$t('inventory.adjust')}: ${product.name}`"
                                @click="adjust(product)"
                            >
                                {{ $t('inventory.adjust') }}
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
                            <TableHead>{{ $t('inventory.product') }}</TableHead>
                            <TableHead>{{ $t('products.barcode') }}</TableHead>
                            <TableHead>{{ $t('products.sku') }}</TableHead>
                            <TableHead class="text-right">{{
                                $t('inventory.stock')
                            }}</TableHead>
                            <TableHead class="text-right">{{
                                $t('inventory.min_stock')
                            }}</TableHead>
                            <TableHead class="text-right">{{
                                $t('Actions')
                            }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="product in products.data"
                            :key="product.id"
                        >
                            <TableCell class="font-medium">
                                <div class="flex items-center gap-2">
                                    <div
                                        class="size-10 shrink-0 overflow-hidden rounded-md"
                                    >
                                        <ProductImage
                                            :src="product.image_url"
                                            alt=""
                                        />
                                    </div>
                                    <span>
                                        {{ product.name }}
                                        <Badge
                                            v-if="product.low"
                                            variant="destructive"
                                            class="ml-2"
                                        >
                                            {{ $t('inventory.low') }}
                                        </Badge>
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell>{{ product.barcode }}</TableCell>
                            <TableCell>{{ product.sku }}</TableCell>
                            <TableCell class="text-right">
                                {{ formatQuantity(product.stock) }}
                                {{ $t(`units.${product.unit}`) }}
                            </TableCell>
                            <TableCell class="text-right">
                                {{ formatQuantity(product.min_stock) }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        as-child
                                    >
                                        <Link
                                            :href="movementsHref(product)"
                                            :aria-label="`${$t('inventory.movements')}: ${product.name}`"
                                        >
                                            {{ $t('inventory.movements') }}
                                        </Link>
                                    </Button>
                                    <Button
                                        v-if="canAdjust"
                                        variant="outline"
                                        size="sm"
                                        :aria-label="`${$t('inventory.adjust')}: ${product.name}`"
                                        @click="adjust(product)"
                                    >
                                        {{ $t('inventory.adjust') }}
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableEmpty
                            v-if="products.data.length === 0"
                            :colspan="6"
                        >
                            {{ $t('inventory.no_products') }}
                        </TableEmpty>
                    </TableBody>
                </Table>
            </div>

            <Pagination :links="products.links" />

            <AdjustDialog
                v-model:open="adjustOpen"
                :store-id="storeId"
                :product="target"
            />
        </template>
    </div>
</template>
