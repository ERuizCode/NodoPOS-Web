<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatCents } from '@/lib/money';
import type {
    PurchaseLine,
    PurchaseOption,
    PurchaseProduct,
    PurchaseSupplier,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'purchases.title', href: PurchaseController.index() },
            { title: 'purchases.new', href: PurchaseController.create() },
        ],
    },
});

const props = defineProps<{
    stores: PurchaseOption[];
    suppliers: PurchaseSupplier[];
    results?: PurchaseProduct[];
}>();

const page = usePage();

const format = (cents: number) => formatCents(cents, page.props.locale);

// Reka's Select does not accept empty values, so "none" stands for no supplier.
const NONE = 'none';
const WHOLE_UNITS = ['piece', 'box'];

const pad = (value: number) => String(value).padStart(2, '0');
const nowLocal = () => {
    const now = new Date();

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
};

const storeId = ref(props.stores[0]?.id ?? '');
const supplierId = ref(NONE);
const invoice = ref('');
const purchasedAt = ref(nowLocal());
const notes = ref('');
const search = ref('');
const lines = ref<PurchaseLine[]>([]);
const errors = ref<Record<string, string>>({});
const processing = ref(false);

let searchTimer: ReturnType<typeof setTimeout> | undefined;

const runSearch = () => {
    router.reload({ only: ['results'], data: { search: search.value.trim() } });
};

const onSearchInput = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 300);
};

const addProduct = (product: PurchaseProduct) => {
    const existing = lines.value.find((line) => line.product.id === product.id);

    if (existing) {
        existing.quantity = String(Number(existing.quantity) + 1);
    } else {
        lines.value.push({
            product,
            quantity: '1',
            unitCost:
                product.last_cost_cents === null
                    ? ''
                    : (product.last_cost_cents / 100).toFixed(2),
        });
    }

    search.value = '';
    runSearch();
};

const removeLine = (index: number) => {
    lines.value.splice(index, 1);
};

const quantityStep = (line: PurchaseLine) =>
    WHOLE_UNITS.includes(line.product.unit) ? '1' : '0.001';

// Same formula as App\Services\PurchaseService, for display only (the server recomputes).
const lineTotal = (line: PurchaseLine) =>
    Math.round(
        (Math.round(Number(line.quantity) * 1000) *
            Math.round(Number(line.unitCost) * 100)) /
            1000,
    ) || 0;

const total = computed(() =>
    lines.value.reduce((sum, line) => sum + lineTotal(line), 0),
);

const storeLabel = computed(
    () => props.stores.find((store) => store.id === storeId.value)?.label ?? '',
);

const supplierLabel = computed(
    () =>
        props.suppliers.find((supplier) => supplier.id === supplierId.value)
            ?.name ?? '',
);

const submit = () => {
    const date = new Date(purchasedAt.value);

    router.post(
        PurchaseController.store.url(),
        {
            store_id: storeId.value,
            supplier_id: supplierId.value === NONE ? null : supplierId.value,
            supplier_invoice: invoice.value,
            // Sent as an absolute moment: the browser knows the user's timezone.
            purchased_at: Number.isNaN(date.getTime())
                ? ''
                : date.toISOString(),
            notes: notes.value,
            items: lines.value.map((line) => ({
                product_id: line.product.id,
                quantity: line.quantity,
                unit_cost: line.unitCost,
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
            onSuccess: () => (errors.value = {}),
        },
    );
};
</script>

<template>
    <Head :title="$t('purchases.new')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Heading :title="$t('purchases.new')" />
            <Button variant="outline" as-child>
                <Link :href="PurchaseController.index()">{{
                    $t('purchases.back')
                }}</Link>
            </Button>
        </div>

        <p
            v-if="stores.length === 0"
            class="rounded-md border p-6 text-center text-sm text-muted-foreground"
        >
            {{ $t('purchases.no_stores') }}
        </p>

        <form v-else class="grid min-w-0 gap-4" @submit.prevent="submit">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="grid gap-2">
                    <Label for="purchase-store">{{
                        $t('purchases.store')
                    }}</Label>
                    <Select v-model="storeId">
                        <SelectTrigger id="purchase-store" class="w-full">
                            <SelectValue>{{ storeLabel }}</SelectValue>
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
                    <InputError :message="errors.store_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="purchase-supplier">{{
                        $t('purchases.supplier')
                    }}</Label>
                    <Select v-model="supplierId">
                        <SelectTrigger id="purchase-supplier" class="w-full">
                            <SelectValue>{{
                                supplierId === NONE
                                    ? $t('purchases.no_supplier')
                                    : supplierLabel
                            }}</SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="NONE">{{
                                $t('purchases.no_supplier')
                            }}</SelectItem>
                            <SelectItem
                                v-for="supplier in suppliers"
                                :key="supplier.id"
                                :value="supplier.id"
                            >
                                {{ supplier.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="errors.supplier_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="purchase-invoice">{{
                        $t('purchases.invoice')
                    }}</Label>
                    <Input
                        id="purchase-invoice"
                        v-model="invoice"
                        maxlength="50"
                        autocomplete="off"
                    />
                    <InputError :message="errors.supplier_invoice" />
                </div>
                <div class="grid gap-2">
                    <Label for="purchase-date">{{
                        $t('purchases.date')
                    }}</Label>
                    <Input
                        id="purchase-date"
                        v-model="purchasedAt"
                        type="datetime-local"
                        required
                    />
                    <InputError :message="errors.purchased_at" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="purchase-notes">{{ $t('purchases.notes') }}</Label>
                <Textarea
                    id="purchase-notes"
                    v-model="notes"
                    maxlength="1000"
                />
                <InputError :message="errors.notes" />
            </div>

            <div class="grid gap-2">
                <Label for="purchase-search">{{
                    $t('purchases.search_product')
                }}</Label>
                <Input
                    id="purchase-search"
                    v-model="search"
                    type="search"
                    autocomplete="off"
                    :placeholder="$t('purchases.search_product')"
                    @input="onSearchInput"
                    @keydown.enter.prevent="runSearch"
                />
                <div
                    v-if="search.trim() !== '' && results"
                    class="rounded-md border"
                >
                    <p
                        v-if="results.length === 0"
                        class="p-3 text-sm text-muted-foreground"
                    >
                        {{ $t('purchases.no_results') }}
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="product in results"
                            :key="product.id"
                            class="flex items-center justify-between gap-2 p-2 text-sm"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">
                                    {{ product.name }}
                                </div>
                                <div
                                    class="text-xs break-words text-muted-foreground"
                                >
                                    {{ product.barcode ?? product.sku }}
                                    <template
                                        v-if="product.last_cost_cents !== null"
                                    >
                                        · {{ $t('purchases.last_cost') }}:
                                        {{ format(product.last_cost_cents) }}
                                    </template>
                                </div>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                class="shrink-0"
                                :aria-label="`${$t('purchases.add_product')}: ${product.name}`"
                                @click="addProduct(product)"
                            >
                                {{ $t('purchases.add_product') }}
                            </Button>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="grid gap-2">
                <h2 class="text-sm font-medium">{{ $t('purchases.items') }}</h2>
                <p
                    v-if="lines.length === 0"
                    class="rounded-md border p-6 text-center text-sm text-muted-foreground"
                >
                    {{ $t('purchases.empty_items') }}
                </p>
                <ul v-else class="space-y-2">
                    <li
                        v-for="(line, index) in lines"
                        :key="line.product.id"
                        class="grid gap-3 rounded-md border p-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <span class="min-w-0 font-medium break-words">{{
                                line.product.name
                            }}</span>
                            <span class="shrink-0 font-semibold">{{
                                format(lineTotal(line))
                            }}</span>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <Label :for="`quantity-${index}`">
                                    {{ $t('purchases.quantity') }}
                                    ({{ $t(`units.${line.product.unit}`) }})
                                </Label>
                                <Input
                                    :id="`quantity-${index}`"
                                    v-model="line.quantity"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    max="999999"
                                    :step="quantityStep(line)"
                                    required
                                />
                                <InputError
                                    :message="errors[`items.${index}.quantity`]"
                                />
                            </div>
                            <div class="grid gap-1">
                                <Label :for="`cost-${index}`">{{
                                    $t('purchases.unit_cost')
                                }}</Label>
                                <Input
                                    :id="`cost-${index}`"
                                    v-model="line.unitCost"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    max="9999999.99"
                                    step="0.01"
                                    required
                                />
                                <InputError
                                    :message="
                                        errors[`items.${index}.unit_cost`]
                                    "
                                />
                            </div>
                        </div>
                        <InputError
                            :message="errors[`items.${index}.product_id`]"
                        />
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                :aria-label="`${$t('purchases.remove')}: ${line.product.name}`"
                                @click="removeLine(index)"
                            >
                                {{ $t('purchases.remove') }}
                            </Button>
                        </div>
                    </li>
                </ul>
                <InputError :message="errors.items" />
            </div>

            <div
                class="flex flex-wrap items-center justify-between gap-3 border-t pt-3"
            >
                <p class="text-xl font-semibold">
                    {{ $t('purchases.total') }}: {{ format(total) }}
                    <span class="text-xs font-normal text-muted-foreground">
                        ({{ $t('purchases.tax_included') }})
                    </span>
                </p>
                <Button
                    type="submit"
                    :disabled="processing || lines.length === 0"
                >
                    {{ $t('purchases.save') }}
                </Button>
            </div>
        </form>
    </div>
</template>
