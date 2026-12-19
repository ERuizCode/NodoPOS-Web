<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import StockTransferController from '@/actions/App/Http/Controllers/StockTransferController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import ProductPickCard from '@/components/ProductPickCard.vue';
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
import { formatQuantity, isWholeUnit, toThousandths } from '@/lib/quantity';
import type { InventoryOption, TransferLine, TransferProduct } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'transfers.title',
                href: StockTransferController.index(),
            },
            {
                title: 'transfers.new',
                href: StockTransferController.create(),
            },
        ],
    },
});

const props = defineProps<{
    fromStores: InventoryOption[];
    toStores: InventoryOption[];
    results: TransferProduct[];
}>();

// The server lists the origin named in the URL (after a reload), else the first store.
const requestedFrom = new URLSearchParams(window.location.search).get(
    'from_store_id',
);
const fromId = ref(
    props.fromStores.find((store) => store.id === requestedFrom)?.id ??
        props.fromStores[0]?.id ??
        '',
);
const toId = ref(
    props.toStores.find((store) => store.id !== fromId.value)?.id ?? '',
);
const notes = ref('');
const search = ref('');
const lines = ref<TransferLine[]>([]);
const errors = ref<Record<string, string>>({});
const processing = ref(false);

const label = (stores: InventoryOption[], id: string) =>
    stores.find((store) => store.id === id)?.label ?? '';

let searchTimer: ReturnType<typeof setTimeout> | undefined;

const runSearch = () => {
    router.reload({
        only: ['results'],
        data: { search: search.value.trim(), from_store_id: fromId.value },
    });
};

const onSearchInput = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 300);
};

// Stock shown in the lines belongs to the origin, so changing it starts over.
watch(fromId, () => {
    lines.value = [];
    search.value = '';
    runSearch();
});

const addProduct = (product: TransferProduct) => {
    const existing = lines.value.find((line) => line.product.id === product.id);

    if (existing) {
        existing.quantity = String(Number(existing.quantity) + 1);
    } else {
        lines.value.push({ product, quantity: '1' });
    }
};

// Two rows of cards only; searching finds the rest.
const twoRows = useTwoRowLimit();
const visibleResults = computed(() => props.results.slice(0, twoRows.value));

const inList = (product: TransferProduct) =>
    toThousandths(
        lines.value.find((line) => line.product.id === product.id)?.quantity ??
            0,
    );

const decreaseProduct = (product: TransferProduct) => {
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

const exceeds = (line: TransferLine) =>
    toThousandths(line.quantity) > line.product.stock;

const canSubmit = computed(
    () =>
        lines.value.length > 0 &&
        fromId.value !== '' &&
        toId.value !== '' &&
        fromId.value !== toId.value &&
        !lines.value.some(exceeds),
);

const submit = () =>
    router.post(
        StockTransferController.store.url(),
        {
            from_store_id: fromId.value,
            to_store_id: toId.value,
            notes: notes.value,
            items: lines.value.map((line) => ({
                product_id: line.product.id,
                quantity: line.quantity,
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => (errors.value = bag),
        },
    );
</script>

<template>
    <Head :title="$t('transfers.new')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <Heading :title="$t('transfers.new')" />
            <Button variant="outline" as-child>
                <Link :href="StockTransferController.index()">{{
                    $t('transfers.back')
                }}</Link>
            </Button>
        </div>

        <p
            v-if="fromStores.length === 0"
            class="rounded-md border p-6 text-center text-sm text-muted-foreground"
        >
            {{ $t('purchases.no_stores') }}
        </p>

        <form v-else class="grid min-w-0 gap-4" @submit.prevent="submit">
            <RequiredNote />
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="transfer-from">{{
                        $t('transfers.from')
                    }}</Label>
                    <Select v-model="fromId">
                        <SelectTrigger id="transfer-from" class="w-full">
                            <SelectValue>{{
                                label(fromStores, fromId)
                            }}</SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="store in fromStores"
                                :key="store.id"
                                :value="store.id"
                            >
                                {{ store.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="errors.from_store_id" />
                </div>
                <div class="grid gap-2">
                    <Label for="transfer-to">{{ $t('transfers.to') }}</Label>
                    <Select v-model="toId">
                        <SelectTrigger id="transfer-to" class="w-full">
                            <SelectValue>{{
                                label(toStores, toId)
                            }}</SelectValue>
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="store in toStores"
                                :key="store.id"
                                :value="store.id"
                                :disabled="store.id === fromId"
                            >
                                {{ store.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="toStores.every((store) => store.id === fromId)"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('transfers.no_destination') }}
                    </p>
                    <InputError :message="errors.to_store_id" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label for="transfer-notes">{{ $t('inventory.notes') }}</Label>
                <Textarea id="transfer-notes" v-model="notes" maxlength="500" />
                <InputError :message="errors.notes" />
            </div>

            <div class="grid gap-2">
                <Label for="transfer-search">{{
                    $t('purchases.search_product')
                }}</Label>
                <Input
                    id="transfer-search"
                    v-model="search"
                    type="search"
                    autocomplete="off"
                    :placeholder="$t('purchases.search_product')"
                    @input="onSearchInput"
                    @keydown.enter.prevent="runSearch"
                />
                <p
                    v-if="search.trim() !== '' && results.length === 0"
                    class="rounded-md border p-3 text-sm text-muted-foreground"
                >
                    {{ $t('purchases.no_results') }}
                </p>
                <div
                    v-else-if="results.length > 0"
                    class="grid grid-cols-3 gap-2 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 xl:grid-cols-8"
                >
                    <ProductPickCard
                        v-for="product in visibleResults"
                        :key="product.id"
                        :name="product.name"
                        :image-url="product.image_url"
                        :count="inList(product)"
                        @add="addProduct(product)"
                        @decrease="decreaseProduct(product)"
                    >
                        <div
                            class="truncate text-muted-foreground"
                            :title="$t('transfers.stock_at_origin')"
                        >
                            {{ $t('inventory.stock') }}
                        </div>
                        <div
                            class="text-sm font-semibold"
                            :class="{ 'text-destructive': product.stock <= 0 }"
                        >
                            {{ formatQuantity(product.stock) }}
                            <span class="text-xs font-normal">{{
                                $t(`units.${product.unit}`)
                            }}</span>
                        </div>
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
                        class="flex flex-wrap items-end justify-between gap-3 rounded-md border p-3"
                    >
                        <div class="grid min-w-0 flex-1 gap-1">
                            <span class="font-medium break-words">{{
                                line.product.name
                            }}</span>
                            <span class="text-xs text-muted-foreground">
                                {{ $t('transfers.stock_at_origin') }}:
                                {{ formatQuantity(line.product.stock) }}
                            </span>
                        </div>
                        <div class="grid gap-1">
                            <Label :for="`transfer-quantity-${index}`" required>
                                {{ $t('purchases.quantity') }}
                                ({{ $t(`units.${line.product.unit}`) }})
                            </Label>
                            <Input
                                :id="`transfer-quantity-${index}`"
                                v-model="line.quantity"
                                type="number"
                                inputmode="decimal"
                                min="0"
                                max="999999"
                                class="w-32"
                                :step="
                                    isWholeUnit(line.product.unit)
                                        ? '1'
                                        : '0.001'
                                "
                                required
                            />
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :aria-label="`${$t('purchases.remove')}: ${line.product.name}`"
                            @click="lines.splice(index, 1)"
                        >
                            {{ $t('purchases.remove') }}
                        </Button>
                        <p
                            v-if="exceeds(line)"
                            class="w-full text-xs text-amber-600"
                        >
                            {{ $t('transfers.exceeds_stock') }}
                        </p>
                        <InputError
                            class="w-full"
                            :message="
                                errors[`items.${index}.quantity`] ??
                                errors[`items.${index}.product_id`]
                            "
                        />
                    </li>
                </ul>
                <InputError :message="errors.items" />
            </div>

            <div class="flex justify-end border-t pt-3">
                <Button type="submit" :disabled="processing || !canSubmit">
                    {{ $t('transfers.send') }}
                </Button>
            </div>
        </form>
    </div>
</template>
