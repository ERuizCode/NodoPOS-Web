<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import PurchaseController from '@/actions/App/Http/Controllers/PurchaseController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ProductPickCard from '@/components/ProductPickCard.vue';
import QuickProductDialog from '@/components/purchases/QuickProductDialog.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { useTwoRowLimit } from '@/composables/useTwoRowLimit';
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
import { centsToInput, toCents, useFormatCents } from '@/lib/money';
import type {
    PurchaseLine,
    PurchaseOption,
    PurchaseProduct,
    PurchaseSupplier,
} from '@/types';
import { stepFor, toThousandths } from '@/lib/quantity';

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
    results: PurchaseProduct[];
    // Null when the user may not create products.
    categories: { id: string; name: string }[] | null;
    units: string[];
    defaultTaxRate: string;
}>();

const format = useFormatCents();

// Reka's Select does not accept empty values, so "none" stands for no supplier.
const NONE = 'none';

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
const newProductOpen = ref(false);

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
                    : centsToInput(product.last_cost_cents),
        });
    }
};

// Two rows of cards only; searching finds the rest.
const twoRows = useTwoRowLimit();
const visibleResults = computed(() =>
    props.results.slice(0, twoRows.value - (props.categories ? 1 : 0)),
);

const inList = (product: PurchaseProduct) =>
    toThousandths(
        lines.value.find((line) => line.product.id === product.id)?.quantity ??
            0,
    );

const decreaseProduct = (product: PurchaseProduct) => {
    const index = lines.value.findIndex(
        (line) => line.product.id === product.id,
    );
    const line = lines.value[index];

    if (!line) {
        return;
    }

    if (Number(line.quantity) > 1) {
        line.quantity = String(Number(line.quantity) - 1);
    } else {
        lines.value.splice(index, 1);
    }
};

const removeLine = (index: number) => {
    lines.value.splice(index, 1);
};

const quantityStep = (line: PurchaseLine) => stepFor(line.product.unit);

// Same formula as App\Services\PurchaseService, for display only (the server recomputes).
const lineTotal = (line: PurchaseLine) =>
    Math.round(
        (toThousandths(line.quantity) * toCents(line.unitCost)) / 1000,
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
            <RequiredNote />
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
                    <Label for="purchase-date" required>{{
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
                    v-if="search.trim() !== '' && results.length === 0"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-md border p-3 text-sm text-muted-foreground"
                >
                    {{ $t('purchases.no_results') }}
                    <Button
                        v-if="categories"
                        type="button"
                        size="sm"
                        @click="newProductOpen = true"
                    >
                        <Plus class="size-4" />
                        {{
                            $t('purchases.create_named', {
                                name: search.trim(),
                            })
                        }}
                    </Button>
                </div>
                <div
                    v-else-if="results.length > 0 || categories"
                    class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 xl:grid-cols-8"
                >
                    <button
                        v-if="categories"
                        type="button"
                        class="flex flex-col items-center justify-center gap-2 rounded-md border-2 border-dashed p-2 text-center text-xs font-medium transition-colors outline-none hover:border-primary hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        @click="newProductOpen = true"
                    >
                        <span
                            class="flex size-10 items-center justify-center rounded-full bg-primary text-primary-foreground"
                        >
                            <Plus class="size-5" />
                        </span>
                        {{ $t('purchases.new_product') }}
                    </button>
                    <ProductPickCard
                        v-for="product in visibleResults"
                        :key="product.id"
                        :name="product.name"
                        :image-url="product.image_url"
                        :count="inList(product)"
                        @add="addProduct(product)"
                        @decrease="decreaseProduct(product)"
                    >
                        <template v-if="product.last_cost_cents !== null">
                            <div class="truncate text-muted-foreground">
                                {{ $t('purchases.last_cost') }}
                            </div>
                            <div class="text-sm font-semibold">
                                {{ format(product.last_cost_cents) }}
                            </div>
                        </template>
                    </ProductPickCard>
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
                                <Label :for="`quantity-${index}`" required>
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
                                <Label :for="`cost-${index}`" required>{{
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

        <QuickProductDialog
            v-if="categories"
            v-model:open="newProductOpen"
            :initial="search"
            :categories="categories"
            :units="units"
            :default-tax-rate="defaultTaxRate"
            @created="addProduct"
        />
    </div>
</template>
