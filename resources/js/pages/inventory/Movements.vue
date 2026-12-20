<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import InventoryCountController from '@/actions/App/Http/Controllers/InventoryCountController';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import Heading from '@/components/Heading.vue';
import AdjustDialog from '@/components/inventory/AdjustDialog.vue';
import Pagination from '@/components/Pagination.vue';
import ProductImage from '@/components/ProductImage.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { MOVEMENT_ICONS } from '@/lib/movementIcons';
import { formatQuantity, signed } from '@/lib/quantity';
import type {
    InventoryOption,
    MovementProduct,
    MovementRow,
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
    product: MovementProduct;
    store: InventoryOption;
    movements: Paginated<MovementRow>;
    canAdjust: boolean;
}>();

const formatDate = useFormatDate();

const SOURCE_PAGES = {
    sale: SaleController.show,
    purchase: PurchaseController.show,
    count: InventoryCountController.show,
    transfer: StockTransferController.show,
};

const sourceHref = (source: NonNullable<MovementRow['source']>) =>
    SOURCE_PAGES[source.type](source.id);

const adjustOpen = ref(false);
const target = () => ({
    id: props.product.id,
    name: props.product.name,
    unit: props.product.unit,
    stock: props.product.stock,
});
</script>

<template>
    <Head :title="`${$t('inventory.movements')}: ${product.name}`" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="flex items-center gap-3">
                <div class="size-10 shrink-0 overflow-hidden rounded-md">
                    <ProductImage :src="product.image_url" alt="" />
                </div>
                <Heading
                    :title="product.name"
                    :description="`${store.label} · ${[product.barcode, product.sku].filter(Boolean).join(' · ')}`"
                />
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link
                        :href="
                            InventoryController.index({
                                query: { store_id: store.id },
                            })
                        "
                    >
                        {{ $t('inventory.back') }}
                    </Link>
                </Button>
                <Button v-if="canAdjust" @click="adjustOpen = true">
                    {{ $t('inventory.adjust') }}
                </Button>
            </div>
        </div>

        <Card>
            <CardContent>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('inventory.stock') }}
                        </dt>
                        <dd class="text-lg font-semibold">
                            {{ formatQuantity(product.stock) }}
                            {{ $t(`units.${product.unit}`) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ $t('inventory.min_stock') }}
                        </dt>
                        <dd class="text-lg font-semibold">
                            {{ formatQuantity(product.min_stock) }}
                            {{ $t(`units.${product.unit}`) }}
                        </dd>
                    </div>
                </dl>
            </CardContent>
        </Card>

        <!-- Phones: cards. -->
        <div class="space-y-2 md:hidden">
            <p
                v-if="movements.data.length === 0"
                class="rounded-md border p-6 text-center text-sm text-muted-foreground"
            >
                {{ $t('inventory.no_movements') }}
            </p>
            <Card v-for="movement in movements.data" :key="movement.id">
                <CardContent class="space-y-1">
                    <div class="flex items-start justify-between gap-2">
                        <Badge variant="secondary">
                            <component
                                :is="MOVEMENT_ICONS[movement.type]"
                                v-if="MOVEMENT_ICONS[movement.type]"
                                aria-hidden="true"
                            />
                            {{ $t(`inventory.types.${movement.type}`) }}
                        </Badge>
                        <span
                            class="font-semibold"
                            :class="
                                movement.quantity < 0
                                    ? 'text-destructive'
                                    : 'text-green-700 dark:text-green-400'
                            "
                        >
                            {{ signed(movement.quantity) }}
                            {{ $t(`units.${product.unit}`) }}
                        </span>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ formatDate(movement.occurred_at) }}
                        <template v-if="movement.user">
                            · {{ movement.user }}
                        </template>
                    </p>
                    <p v-if="movement.source" class="text-xs break-all">
                        <Link
                            v-if="movement.source.linkable"
                            :href="sourceHref(movement.source)"
                            class="underline"
                        >
                            {{ movement.source.label }}
                        </Link>
                        <template v-else>{{ movement.source.label }}</template>
                    </p>
                    <p
                        v-if="movement.notes"
                        class="text-sm break-words text-muted-foreground"
                    >
                        {{ movement.notes }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Tablets and desktops: table. -->
        <div class="hidden rounded-md border md:block">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('inventory.date') }}</TableHead>
                        <TableHead>{{ $t('inventory.type') }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('inventory.quantity')
                        }}</TableHead>
                        <TableHead>{{ $t('inventory.user') }}</TableHead>
                        <TableHead>{{ $t('inventory.source') }}</TableHead>
                        <TableHead>{{ $t('inventory.notes') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="movement in movements.data"
                        :key="movement.id"
                    >
                        <TableCell>{{
                            formatDate(movement.occurred_at)
                        }}</TableCell>
                        <TableCell>
                            <Badge variant="secondary">
                                <component
                                    :is="MOVEMENT_ICONS[movement.type]"
                                    v-if="MOVEMENT_ICONS[movement.type]"
                                    aria-hidden="true"
                                />
                                {{ $t(`inventory.types.${movement.type}`) }}
                            </Badge>
                        </TableCell>
                        <TableCell
                            class="text-right font-medium"
                            :class="
                                movement.quantity < 0
                                    ? 'text-destructive'
                                    : 'text-green-700 dark:text-green-400'
                            "
                        >
                            {{ signed(movement.quantity) }}
                            {{ $t(`units.${product.unit}`) }}
                        </TableCell>
                        <TableCell>{{ movement.user }}</TableCell>
                        <TableCell>
                            <template v-if="movement.source">
                                <Link
                                    v-if="movement.source.linkable"
                                    :href="sourceHref(movement.source)"
                                    class="underline"
                                >
                                    {{ movement.source.label }}
                                </Link>
                                <template v-else>{{
                                    movement.source.label
                                }}</template>
                            </template>
                        </TableCell>
                        <TableCell class="break-words whitespace-normal">{{
                            movement.notes
                        }}</TableCell>
                    </TableRow>
                    <TableEmpty v-if="movements.data.length === 0" :colspan="6">
                        {{ $t('inventory.no_movements') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="movements.links" />

        <AdjustDialog
            v-model:open="adjustOpen"
            :store-id="store.id"
            :product="target()"
        />
    </div>
</template>
