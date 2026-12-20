<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import InventoryController from '@/actions/App/Http/Controllers/InventoryController';
import InventoryCountController from '@/actions/App/Http/Controllers/InventoryCountController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import Pagination from '@/components/Pagination.vue';
import ProductImage from '@/components/ProductImage.vue';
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
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useFormatDate } from '@/composables/useFormatDate';
import { formatQuantity, signed, stepFor, toThousandths } from '@/lib/quantity';
import { statusIcon, statusVariant } from '@/lib/status';
import type {
    InventoryCountDetail,
    InventoryCountProduct,
    Paginated,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'inventory.title', href: InventoryController.index() },
            {
                title: 'inventory_counts.title',
                href: InventoryCountController.index(),
            },
        ],
    },
});

const props = defineProps<{
    count: InventoryCountDetail;
    products: Paginated<InventoryCountProduct>;
    filters: { search: string };
    canEdit: boolean;
}>();

const formatAt = useFormatDate();

const formatDate = (value: string | null) => (value ? formatAt(value) : '');

const search = ref(props.filters.search);

const visit = useDebounceFn(
    () =>
        router.get(
            InventoryCountController.show.url(props.count.id, {
                query: { search: search.value },
            }),
            {},
            { preserveState: true, replace: true },
        ),
    300,
);

watch(search, () => visit());

// Typed quantities (decimal strings) per product, kept across searches and pages until saved;
// baseline is what the server has.
const typed = ref<Record<string, string>>({});
const baseline = ref<Record<string, string>>({});

const initial = (product: InventoryCountProduct) =>
    product.counted === null ? '' : formatQuantity(product.counted);

// "2.5" and "2.50" are the same count.
const differs = (a = '', b = '') =>
    (a === '') !== (b === '') || Number(a) !== Number(b);

watch(
    () => props.products.data,
    (rows) => {
        for (const product of rows) {
            const fresh = initial(product);

            if (
                !(product.id in typed.value) ||
                !differs(typed.value[product.id], baseline.value[product.id])
            ) {
                typed.value[product.id] = fresh;
            }

            baseline.value[product.id] = fresh;
        }
    },
    { immediate: true },
);

const changed = computed(() =>
    Object.keys(typed.value).filter((id) =>
        differs(typed.value[id], baseline.value[id]),
    ),
);

const preview = (product: InventoryCountProduct) => {
    const value = typed.value[product.id] ?? '';

    if (value === '' || product.stock === null) {
        return null;
    }

    return toThousandths(value) - product.stock;
};

const errors = ref<Record<string, string>>({});
const processing = ref(false);

const lineError = (product: InventoryCountProduct) => {
    const index = changed.value.indexOf(product.id);

    return index === -1 ? undefined : errors.value[`lines.${index}.counted`];
};

const save = () => {
    const ids = changed.value;

    router.put(
        InventoryCountController.update.url(props.count.id),
        {
            lines: ids.map((id) => ({
                product_id: id,
                counted: typed.value[id] === '' ? null : typed.value[id],
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onSuccess: () => {
                errors.value = {};
                // Lines saved from other pages are not in the reloaded rows.
                ids.forEach((id) => (baseline.value[id] = typed.value[id]));
            },
        },
    );
};

const confirm = ref<'apply' | 'cancel' | null>(null);

const finish = () => {
    const action =
        confirm.value === 'apply'
            ? InventoryCountController.apply
            : InventoryCountController.cancel;

    router.post(
        action.url(props.count.id),
        {},
        {
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onSuccess: () => (confirm.value = null),
        },
    );
};

const step = (unit: string) => stepFor(unit);
</script>

<template>
    <Head :title="$t('inventory_counts.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <Heading
                :title="count.store"
                :description="
                    count.category ?? $t('inventory_counts.all_products')
                "
            />
            <Badge :variant="statusVariant(count.status)">
                <component
                    :is="statusIcon(count.status)"
                    v-if="statusIcon(count.status)"
                    aria-hidden="true"
                />
                {{ $t(`inventory_counts.status_${count.status}`) }}
            </Badge>
        </div>

        <div class="grid gap-1 text-sm text-muted-foreground">
            <p>
                {{ $t('inventory_counts.started_by') }}: {{ count.user }} ·
                {{ formatDate(count.created_at) }}
            </p>
            <p v-if="count.applied_by">
                {{ $t('inventory_counts.applied_by') }}:
                {{ count.applied_by }} · {{ formatDate(count.applied_at) }}
            </p>
            <p v-if="count.notes">{{ count.notes }}</p>
            <p>
                {{ $t('inventory_counts.products_counted') }}:
                {{ count.items_count }}
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Input
                v-model="search"
                type="search"
                autocomplete="off"
                class="max-w-sm"
                :aria-label="$t('inventory.search')"
                :placeholder="$t('inventory.search')"
            />
            <template v-if="canEdit">
                <Button
                    :disabled="processing || changed.length === 0"
                    @click="save"
                >
                    {{ $t('inventory_counts.save') }}
                </Button>
                <Button
                    variant="outline"
                    :disabled="processing || changed.length > 0"
                    @click="confirm = 'apply'"
                >
                    {{ $t('inventory_counts.apply') }}
                </Button>
                <Button
                    variant="ghost"
                    :disabled="processing"
                    @click="confirm = 'cancel'"
                >
                    {{ $t('inventory_counts.cancel') }}
                </Button>
            </template>
        </div>
        <p v-if="canEdit && changed.length > 0" class="text-sm text-amber-600">
            {{ $t('inventory_counts.unsaved') }}
        </p>
        <InputError :message="errors.lines ?? errors.count" />

        <div class="overflow-x-auto rounded-md border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ $t('inventory.product') }}</TableHead>
                        <TableHead class="text-right max-md:hidden">{{
                            count.status === 'open'
                                ? $t('inventory_counts.current')
                                : $t('inventory_counts.expected')
                        }}</TableHead>
                        <TableHead class="w-40">{{
                            $t('inventory_counts.counted')
                        }}</TableHead>
                        <TableHead class="text-right">{{
                            $t('inventory_counts.difference')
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
                                <div>
                                    {{ product.name }}
                                    <div class="text-xs text-muted-foreground">
                                        {{
                                            [product.barcode, product.sku]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </div>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="text-right max-md:hidden">
                            <template v-if="product.stock !== null">
                                {{ formatQuantity(product.stock) }}
                                {{ $t(`units.${product.unit}`) }}
                            </template>
                        </TableCell>
                        <TableCell>
                            <QuantityInput
                                v-if="canEdit"
                                v-model="typed[product.id]"
                                class="w-40"
                                :step="step(product.unit)"
                                :label="product.name"
                                :aria-label="`${$t('inventory_counts.counted')}: ${product.name}`"
                            />
                            <template v-else-if="product.counted !== null">
                                {{ formatQuantity(product.counted) }}
                                {{ $t(`units.${product.unit}`) }}
                            </template>
                            <InputError :message="lineError(product)" />
                        </TableCell>
                        <TableCell
                            class="text-right font-medium"
                            :class="{
                                'text-destructive':
                                    (product.difference ??
                                        preview(product) ??
                                        0) < 0,
                                'text-emerald-600':
                                    (product.difference ??
                                        preview(product) ??
                                        0) > 0,
                            }"
                        >
                            <template
                                v-if="
                                    (product.difference ?? preview(product)) !==
                                    null
                                "
                            >
                                {{
                                    signed(
                                        product.difference ??
                                            preview(product) ??
                                            0,
                                    )
                                }}
                            </template>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="products.data.length === 0" :colspan="4">
                        {{ $t('inventory.no_products') }}
                    </TableEmpty>
                </TableBody>
            </Table>
        </div>

        <Pagination :links="products.links" />

        <Dialog
            :open="confirm !== null"
            @update:open="(value) => !value && (confirm = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        confirm === 'apply'
                            ? $t('inventory_counts.apply')
                            : $t('inventory_counts.cancel')
                    }}</DialogTitle>
                    <DialogDescription>{{
                        confirm === 'apply'
                            ? $t('inventory_counts.apply_confirm', {
                                  count: String(count.items_count),
                              })
                            : $t('inventory_counts.cancel_confirm')
                    }}</DialogDescription>
                </DialogHeader>
                <InputError :message="errors.count" />
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">
                            {{ $t('common.close') }}
                        </Button>
                    </DialogClose>
                    <Button
                        :variant="
                            confirm === 'apply' ? 'default' : 'destructive'
                        "
                        :disabled="processing"
                        @click="finish"
                    >
                        {{
                            confirm === 'apply'
                                ? $t('inventory_counts.apply')
                                : $t('inventory_counts.cancel')
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
