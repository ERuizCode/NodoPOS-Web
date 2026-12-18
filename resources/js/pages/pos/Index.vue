<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { ImageOff, Minus, Plus, X } from '@lucide/vue';
import {
    HoverCardContent,
    HoverCardPortal,
    HoverCardRoot,
    HoverCardTrigger,
} from 'reka-ui';
import { useEventListener, useStorage } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import PosController from '@/actions/App/Http/Controllers/PosController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { confirmDelete } from '@/lib/confirm';
import { formatDateTime } from '@/lib/date';
import { useFormatCents } from '@/lib/money';
import { formatQuantity, stepFor } from '@/lib/quantity';
import { lineTotals, saleTotals, toCents, unitPrice } from '@/lib/sale';
import type { SaleDiscount } from '@/lib/sale';
import type {
    CartItem,
    DiscountType,
    LastSale,
    PaymentMethod,
    ParkedSale,
    PaymentRow,
    PosCategory,
    PosCustomer,
    PosProduct,
    PosSession,
} from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'pos.title', href: PosController.index() }],
    },
});

const props = defineProps<{
    session: PosSession;
    results: PosProduct[];
    categories: PosCategory[];
    customers?: PosCustomer[];
    canDiscount: boolean;
    lastSale: LastSale | null;
}>();

const page = usePage();

const format = useFormatCents();

const METHODS: PaymentMethod[] = ['cash', 'card', 'transfer'];

const searchInput = ref<InstanceType<typeof Input> | null>(null);
const search = ref('');
const category = ref('');
// Same key as PosController::TOP_SELLERS.
const TOP_SELLERS = 'top';
const cart = ref<CartItem[]>([]);
const customer = ref<PosCustomer | null>(null);
const customerSearch = ref('');

// Credit is offered only for a customer that has it; the server checks the limit.
const methods = computed<PaymentMethod[]>(() =>
    customer.value?.credit_available_cents != null
        ? [...METHODS, 'credit']
        : METHODS,
);
const dialogOpen = ref(false);
const payments = ref<PaymentRow[]>([]);
const errors = ref<Record<string, string>>({});
const processing = ref(false);

// On touch screens focusing the search pops the keyboard up over the products, so only desktops get it.
const isTouch = window.matchMedia('(pointer: coarse)').matches;

const focusSearch = () =>
    isTouch ||
    nextTick(() =>
        (searchInput.value?.$el as HTMLInputElement | undefined)?.focus(),
    );

onMounted(() => {
    // The initial list comes from the server: only reload it when the URL carries a search.
    const params = new URLSearchParams(window.location.search);
    const initial = params.get('search');
    const initialCategory = params.get('category');

    // A category that no longer exists (deleted or emptied) falls back to all.
    if (
        initialCategory === TOP_SELLERS ||
        (initialCategory &&
            props.categories.some((item) => item.id === initialCategory))
    ) {
        category.value = initialCategory;
    }

    if (initial) {
        search.value = initial;
        runSearch();
    }

    focusSearch();
});

let searchTimer: ReturnType<typeof setTimeout> | undefined;

const runSearch = (onDone?: () => void, allCategories = false) => {
    router.reload({
        only: ['results', 'categories'],
        data: {
            search: search.value.trim(),
            category: allCategories ? '' : category.value,
        },
        onSuccess: onDone,
    });
};

const selectCategory = (id: string) => {
    category.value = id;
    runSearch();
};

// A category can vanish (deleted or emptied elsewhere) after a reload: fall back to all.
watch(
    () => props.categories,
    (list) => {
        if (
            category.value !== '' &&
            category.value !== TOP_SELLERS &&
            !list.some((item) => item.id === category.value)
        ) {
            category.value = '';
        }
    },
);

const onSearchInput = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 300);
};

const isExact = (product: PosProduct, code: string) =>
    product.barcode === code || product.sku === code;

// A scanner types the code and Enter: add the product when exactly one matches the code.
const onEnter = () => {
    clearTimeout(searchTimer);

    const code = search.value.trim();

    if (code === '') {
        return;
    }

    // The scanned product may sit outside the selected category, so look in all of them.
    runSearch(() => {
        const exact = props.results.filter((product) => isExact(product, code));

        if (exact.length === 1) {
            addToCart(exact[0]);
        } else {
            runSearch();
        }
    }, true);
};

// A product with variants opens a chooser; the variant is what goes in the cart.
const choosing = ref<PosProduct | null>(null);

const addToCart = (product: PosProduct) => {
    if (product.variants?.length) {
        choosing.value = product;

        return;
    }

    choosing.value = null;
    const existing = cart.value.find((item) => item.product.id === product.id);

    if (existing) {
        existing.quantity = String(Number(existing.quantity) + 1);
    } else {
        cart.value.push({
            product,
            quantity: '1',
            discountType: 'percent',
            discountValue: '',
        });
    }

    // On phones and tablets the cart is out of sight: confirm the tap.
    if (window.matchMedia('(max-width: 1023px)').matches) {
        toast.success(trans('pos.added', { name: product.name }), {
            id: 'pos-added',
            duration: 1500,
            // Bottom toasts would cover the total and the charge button.
            position: 'top-center',
        });
    }

    // An empty search already lists the right products: no reload per tap.
    if (search.value !== '') {
        search.value = '';
        runSearch();
    }

    focusSearch();
};

const removeItem = (index: number) => {
    cart.value.splice(index, 1);
    focusSearch();
};

const quantityStep = (item: CartItem) => stepFor(item.product.unit);

// Units of a product in the cart, in thousandths; a parent counts its variants.
const inCart = (product: PosProduct): number => {
    const ids = product.variants?.length
        ? product.variants.map((variant) => variant.id)
        : [product.id];

    return cart.value
        .filter((item) => ids.includes(item.product.id))
        .reduce(
            (sum, item) => sum + Math.round(Number(item.quantity) * 1000),
            0,
        );
};

const increaseProduct = (product: PosProduct) => {
    const item = cart.value.find((line) => line.product.id === product.id);

    if (item) {
        stepQuantity(item, 1);
    } else {
        addToCart(product);
    }
};

// Going below one step takes the product out of the cart.
const decreaseProduct = (product: PosProduct) => {
    const index = cart.value.findIndex(
        (line) => line.product.id === product.id,
    );

    if (index === -1) {
        return;
    }

    const item = cart.value[index];

    if (Number(item.quantity) <= 1) {
        removeItem(index);
    } else {
        stepQuantity(item, -1);
    }
};

// Whole units step by 1; bulk products by 0.1 (the field still takes any amount).
// Buttons always step by 1, bulk units too; decimals are typed in the quantity field.
const stepQuantity = (item: CartItem, direction: 1 | -1) => {
    const next = Math.round((Number(item.quantity) + direction) * 1000) / 1000;
    item.quantity = String(Math.max(1, next));
};

// A line's discount stays folded until asked for, used or rejected.
const openDiscounts = ref(new Set<string>());
const showDiscount = (item: CartItem, index: number) =>
    openDiscounts.value.has(item.product.id) ||
    item.discountValue !== '' ||
    Boolean(errors.value[`items.${index}.discount_value`]);

const isLowStock = (item: CartItem) =>
    Math.round(Number(item.quantity) * 1000) > item.product.stock;

const saleDiscount = ref<SaleDiscount>({ type: 'percent', value: '' });

const totals = computed(() =>
    saleTotals(cart.value, props.canDiscount ? saleDiscount.value : null),
);

// The server rejects these too; flagging them here keeps the cashier from a failed charge.
const lineProblem = (item: CartItem): string | null => {
    if (!(Number(item.quantity) > 0)) {
        return trans('pos.invalid_amount');
    }

    return lineTotals(item).total < 0 ? trans('pos.discount_too_large') : null;
};

const canCharge = computed(
    () =>
        cart.value.length > 0 &&
        totals.value.total >= 0 &&
        cart.value.every((item) => lineProblem(item) === null),
);

const isWholesale = (item: CartItem) => {
    const quantity = Math.round(Number(item.quantity) * 1000) || 0;

    return unitPrice(item, quantity) !== item.product.price_cents;
};

// Parked sales live only in this browser, per user.
// shortcut: prices and stock are as of parking time (the server recalculates the sale), move to the server if they must follow the cashier across devices.
const parked = useStorage<ParkedSale[]>(
    `nodopos.parked.${page.props.auth.user.id}`,
    [],
);

// Number of the parked sale now in the cart, so parking it again keeps its number.
const resumedNumber = ref<number | null>(null);

// Numbers start at 1 again once nothing is parked.
const nextParkedNumber = () =>
    Math.max(
        0,
        resumedNumber.value ?? 0,
        ...parked.value.map((sale) => sale.number ?? 0),
    ) + 1;

// Sales parked before numbers existed get one now.
parked.value.forEach((sale) => (sale.number ??= nextParkedNumber()));

watch(
    () => cart.value.length === 0,
    (empty) => {
        if (empty) {
            resumedNumber.value = null;
        }
    },
);

// The row keeps every numbered sale in place, the one in the cart included (sale null), by number.
const parkedRow = computed(() => {
    const rows: { number: number; sale: ParkedSale | null }[] =
        parked.value.map((sale) => ({ number: sale.number ?? 0, sale }));

    if (resumedNumber.value !== null) {
        rows.push({ number: resumedNumber.value, sale: null });
    }

    return rows.sort((a, b) => a.number - b.number);
});

// Customer, or first product and how many more: enough to tell sales apart at a glance.
const parkedLabel = (sale: Pick<ParkedSale, 'customer' | 'cart'>) =>
    sale.customer?.name ??
    `${sale.cart[0]?.product.name ?? ''}${sale.cart.length > 1 ? ` +${sale.cart.length - 1}` : ''}`;

const park = () => {
    if (cart.value.length === 0) {
        return;
    }

    const now = new Date();
    const number = resumedNumber.value ?? nextParkedNumber();
    resumedNumber.value = null;

    parked.value = [
        ...parked.value,
        {
            // crypto.randomUUID() needs https; a timestamp plus a random suffix is unique enough per browser.
            id: `${now.getTime()}-${Math.random()}`,
            number,
            parked_at: now.toISOString(),
            customer: customer.value,
            cart: cart.value,
            discount: saleDiscount.value,
        },
    ];
    cart.value = [];
    customer.value = null;
    saleDiscount.value = { type: 'percent', value: '' };
    errors.value = {};
    focusSearch();
};

// Resuming swaps: a sale in progress is parked first, so nothing is lost.
const resume = (sale: ParkedSale) => {
    const rest = parked.value.filter((item) => item.id !== sale.id);
    parked.value = rest;
    park();
    cart.value = sale.cart;
    resumedNumber.value = sale.number ?? null;
    customer.value = sale.customer;
    saleDiscount.value = sale.discount ?? { type: 'percent', value: '' };
    focusSearch();
};

const confirmDiscard = () =>
    confirmDelete(
        trans('pos.discard'),
        trans('pos.parked_discard_confirm'),
        trans('pos.discard'),
    );

const discardParked = async (sale: ParkedSale) => {
    if (await confirmDiscard()) {
        parked.value = parked.value.filter((item) => item.id !== sale.id);
    }
};

// Drops the resumed sale in the cart, as discarding it from the row would.
const discardCurrent = async () => {
    if (await confirmDiscard()) {
        cart.value = [];
        customer.value = null;
        saleDiscount.value = { type: 'percent', value: '' };
        errors.value = {};
        focusSearch();
    }
};

const parkedTotal = (sale: ParkedSale) =>
    saleTotals(sale.cart, sale.discount ?? null).total;

let customerTimer: ReturnType<typeof setTimeout> | undefined;

const searchCustomers = () => {
    clearTimeout(customerTimer);
    customerTimer = setTimeout(
        () =>
            router.reload({
                only: ['customers'],
                data: { customer_search: customerSearch.value.trim() },
            }),
        300,
    );
};

const selectCustomer = (selected: PosCustomer) => {
    customer.value = selected;
    customerSearch.value = '';
};

const paid = computed(() =>
    payments.value.reduce((sum, row) => sum + toCents(row.amount), 0),
);

const remaining = computed(() => totals.value.total - paid.value);

const changeFor = (row: PaymentRow) =>
    row.method === 'cash' && row.tendered !== ''
        ? Math.max(0, toCents(row.tendered) - toCents(row.amount))
        : 0;

const totalChange = computed(() =>
    payments.value.reduce((sum, row) => sum + changeFor(row), 0),
);

const openCharge = () => {
    errors.value = {};
    // A free sale (total 0) has no payments.
    payments.value =
        totals.value.total === 0
            ? []
            : [
                  {
                      method: 'cash',
                      amount: (totals.value.total / 100).toFixed(2),
                      tendered: '',
                      reference: '',
                  },
              ];
    dialogOpen.value = true;
};

// Bills a cashier is handed most often; only those above the amount are offered.
const BILLS = [2000, 5000, 10000, 20000, 50000];
const quickCash = (row: PaymentRow) =>
    BILLS.filter((bill) => bill > toCents(row.amount)).slice(0, 4);

const focusTendered = (event: Event) => {
    if (payments.value[0]?.method === 'cash') {
        event.preventDefault();
        document.getElementById('payment-tendered-0')?.focus();
    }
};

const submitPayment = () => {
    if (!processing.value && remaining.value === 0) {
        confirmSale();
    }
};

// F2 search, F4 charge, F8 park: the usual keys of a counter with a scanner.
useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    if (event.key === 'F2' && !dialogOpen.value) {
        event.preventDefault();
        focusSearch();
    } else if (event.key === 'F4' && canCharge.value && !dialogOpen.value) {
        event.preventDefault();
        openCharge();
    } else if (event.key === 'F8' && !dialogOpen.value) {
        event.preventDefault();
        park();
    }
});

const scrollToCart = () =>
    document
        .getElementById('pos-cart')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });

const addPayment = () => {
    payments.value.push({
        method: payments.value.some((row) => row.method === 'cash')
            ? 'card'
            : 'cash',
        amount: (Math.max(remaining.value, 0) / 100).toFixed(2),
        tendered: '',
        reference: '',
    });
};

const confirmSale = () => {
    router.post(
        PosController.store.url(),
        {
            customer_id: customer.value?.id ?? null,
            discount_type:
                saleDiscount.value.value === ''
                    ? null
                    : saleDiscount.value.type,
            discount_value:
                saleDiscount.value.value === ''
                    ? null
                    : saleDiscount.value.value,
            items: cart.value.map((item) => ({
                product_id: item.product.id,
                quantity: item.quantity,
                discount_type:
                    item.discountValue === '' ? null : item.discountType,
                discount_value:
                    item.discountValue === '' ? null : item.discountValue,
            })),
            payments: payments.value.map((row) => ({
                method: row.method,
                amount: row.amount,
                tendered:
                    row.method === 'cash' && row.tendered !== ''
                        ? row.tendered
                        : null,
                reference:
                    !['cash', 'credit'].includes(row.method) &&
                    row.reference !== ''
                        ? row.reference
                        : null,
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onError: (bag) => {
                errors.value = bag;

                // Cart and customer errors are hidden behind the dialog.
                if (
                    Object.keys(bag).some(
                        (key) =>
                            key.startsWith('items.') || key === 'customer_id',
                    )
                ) {
                    dialogOpen.value = false;
                }
            },
            onSuccess: () => {
                cart.value = [];
                customer.value = null;
                saleDiscount.value = { type: 'percent', value: '' };
                dialogOpen.value = false;
                focusSearch();
            },
        },
    );
};
</script>

<template>
    <Head :title="$t('pos.title')" />

    <div class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4 pb-28 lg:pb-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-2">
                <Heading :title="$t('pos.title')" />
                <!-- Parked sales sit by the title: a click resumes; hovering shows the details and the actions. -->
                <template v-for="row in parkedRow" :key="row.number">
                    <!-- The sale in the cart: highlighted, it is the chosen one; hovering offers to discard it. -->
                    <HoverCardRoot v-if="row.sale === null" :open-delay="200">
                        <span class="inline-flex items-center">
                            <HoverCardTrigger as-child>
                                <Button
                                    type="button"
                                    size="sm"
                                    class="max-w-56"
                                    aria-current="true"
                                    @click="focusSearch"
                                >
                                    <span class="truncate">
                                        #{{ row.number }} ·
                                        {{ parkedLabel({ customer, cart }) }} ·
                                        {{ format(totals.total) }}
                                    </span>
                                </Button>
                            </HoverCardTrigger>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                class="md:hidden"
                                :aria-label="`${$t('pos.discard')}: #${row.number}`"
                                @click="discardCurrent"
                            >
                                <X class="size-4" />
                            </Button>
                        </span>
                        <HoverCardPortal>
                            <HoverCardContent
                                align="start"
                                :side-offset="4"
                                class="z-50 w-60 space-y-2 rounded-md border bg-popover p-3 text-sm text-popover-foreground shadow-md"
                            >
                                <p>
                                    <span class="font-medium">{{
                                        format(totals.total)
                                    }}</span>
                                    ·
                                    {{
                                        customer?.name ?? $t('pos.no_customer')
                                    }}
                                </p>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    @click="discardCurrent"
                                >
                                    {{ $t('pos.discard') }}
                                </Button>
                            </HoverCardContent>
                        </HoverCardPortal>
                    </HoverCardRoot>
                    <HoverCardRoot v-else :open-delay="200">
                        <span class="inline-flex items-center">
                            <HoverCardTrigger as-child>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="max-w-56"
                                    :aria-label="`${$t('pos.resume')}: #${row.sale.number} · ${parkedLabel(row.sale)} · ${format(parkedTotal(row.sale))}`"
                                    @click="resume(row.sale)"
                                >
                                    <span class="truncate">
                                        #{{ row.sale.number }} ·
                                        {{ parkedLabel(row.sale) }} ·
                                        {{ format(parkedTotal(row.sale)) }}
                                    </span>
                                </Button>
                            </HoverCardTrigger>
                            <!-- Touch screens have no hover: discard stays reachable here. -->
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                class="md:hidden"
                                :aria-label="`${$t('pos.discard')}: ${format(parkedTotal(row.sale))}`"
                                @click="discardParked(row.sale)"
                            >
                                <X class="size-4" />
                            </Button>
                        </span>
                        <HoverCardPortal>
                            <HoverCardContent
                                align="start"
                                :side-offset="4"
                                class="z-50 w-60 space-y-2 rounded-md border bg-popover p-3 text-sm text-popover-foreground shadow-md"
                            >
                                <p>
                                    <span class="font-medium">{{
                                        format(parkedTotal(row.sale))
                                    }}</span>
                                    ·
                                    {{
                                        row.sale.customer?.name ??
                                        $t('pos.no_customer')
                                    }}
                                    ·
                                    {{
                                        formatDateTime(
                                            row.sale.parked_at,
                                            page.props.locale,
                                            page.props.timezone,
                                            {
                                                hour: '2-digit',
                                                minute: '2-digit',
                                            },
                                        )
                                    }}
                                </p>
                                <div class="flex gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        @click="resume(row.sale)"
                                    >
                                        {{ $t('pos.resume') }}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        @click="discardParked(row.sale)"
                                    >
                                        {{ $t('pos.discard') }}
                                    </Button>
                                </div>
                            </HoverCardContent>
                        </HoverCardPortal>
                    </HoverCardRoot>
                </template>
            </div>
            <p class="text-sm text-muted-foreground">
                {{ session.store }} · {{ session.register }}
            </p>
        </div>

        <Card v-if="lastSale">
            <CardHeader>
                <CardTitle class="text-sm font-medium">
                    {{ $t('pos.last_sale') }}: {{ lastSale.receipt_number }}
                </CardTitle>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                <span
                    >{{ $t('pos.total') }}:
                    <strong>{{ format(lastSale.total_cents) }}</strong></span
                >
                <span
                    >{{ $t('pos.change') }}:
                    <strong>{{ format(lastSale.change_cents) }}</strong></span
                >
                <Button variant="outline" size="sm" as-child>
                    <a
                        :href="SaleController.receipt.url(lastSale.id)"
                        target="_blank"
                        rel="noopener"
                    >
                        {{ $t('sales.print_receipt') }}
                    </a>
                </Button>
            </CardContent>
        </Card>

        <div class="grid min-w-0 flex-1 gap-4 lg:grid-cols-3">
            <div class="min-w-0 space-y-4 lg:col-span-2">
                <Input
                    ref="searchInput"
                    v-model="search"
                    type="search"
                    :autofocus="!isTouch"
                    autocomplete="off"
                    :aria-label="$t('pos.search_label')"
                    :placeholder="$t('pos.search_placeholder')"
                    @input="onSearchInput"
                    @keydown.enter.prevent="onEnter"
                />
                <p class="hidden text-xs text-muted-foreground lg:block">
                    {{ $t('pos.shortcuts_hint') }}
                </p>

                <div class="flex scrollbar-thin gap-2 overflow-x-auto pb-1">
                    <Button
                        type="button"
                        size="sm"
                        class="shrink-0"
                        :variant="category === '' ? 'default' : 'outline'"
                        :aria-pressed="category === ''"
                        @click="selectCategory('')"
                    >
                        {{ $t('pos.all_categories') }}
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        class="shrink-0"
                        :variant="
                            category === TOP_SELLERS ? 'default' : 'outline'
                        "
                        :aria-pressed="category === TOP_SELLERS"
                        @click="selectCategory(TOP_SELLERS)"
                    >
                        {{ $t('pos.top_sellers') }}
                    </Button>
                    <Button
                        v-for="item in categories"
                        :key="item.id"
                        type="button"
                        size="sm"
                        class="shrink-0"
                        :variant="category === item.id ? 'default' : 'outline'"
                        :aria-pressed="category === item.id"
                        @click="selectCategory(item.id)"
                    >
                        {{ item.name }}
                    </Button>
                </div>

                <div
                    v-if="results.length > 0"
                    class="grid scrollbar-thin grid-cols-3 gap-2 sm:grid-cols-4 lg:max-h-[30rem] lg:overflow-y-auto xl:grid-cols-5"
                >
                    <div
                        v-for="product in results"
                        :key="product.id"
                        class="relative flex flex-col overflow-hidden rounded-md border"
                        :class="{ 'ring-2 ring-primary': inCart(product) > 0 }"
                    >
                        <button
                            type="button"
                            class="flex flex-1 flex-col text-left transition-colors outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            :aria-label="
                                product.variants?.length
                                    ? $t('pos.variants_of', {
                                          name: product.name,
                                          count: String(
                                              product.variants.length,
                                          ),
                                      })
                                    : $t('pos.add_product', {
                                          name: product.name,
                                          price: format(product.price_cents),
                                          stock: formatQuantity(product.stock),
                                      })
                            "
                            @click="addToCart(product)"
                        >
                            <img
                                v-if="product.image_url"
                                :src="product.image_url"
                                :alt="product.name"
                                loading="lazy"
                                class="aspect-[4/3] w-full object-cover"
                            />
                            <div
                                v-else
                                class="flex aspect-[4/3] w-full items-center justify-center bg-muted text-muted-foreground"
                                aria-hidden="true"
                            >
                                <ImageOff class="size-5" />
                            </div>
                            <div class="min-w-0 space-y-0.5 p-1.5 text-xs">
                                <div class="line-clamp-2 font-medium">
                                    {{ product.name }}
                                </div>
                                <div class="text-sm font-semibold">
                                    {{ format(product.price_cents) }}
                                </div>
                                <div
                                    v-if="product.variants?.length"
                                    class="text-muted-foreground"
                                >
                                    {{
                                        $t('pos.variant_count', {
                                            count: String(
                                                product.variants.length,
                                            ),
                                        })
                                    }}
                                </div>
                                <div
                                    v-else
                                    :class="
                                        product.stock <= 0
                                            ? 'text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    {{ $t('pos.stock') }}:
                                    {{ formatQuantity(product.stock) }}
                                </div>
                            </div>
                        </button>
                        <!-- How many are in the cart, like a supermarket app. -->
                        <span
                            v-if="inCart(product) > 0"
                            class="pointer-events-none absolute top-1 right-1 min-w-6 rounded-full bg-primary px-1.5 text-center text-xs leading-6 font-semibold text-primary-foreground"
                            aria-hidden="true"
                        >
                            {{ formatQuantity(inCart(product)) }}
                        </span>
                        <div
                            v-if="!product.variants?.length"
                            class="flex items-center justify-between border-t"
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :disabled="inCart(product) === 0"
                                :aria-label="`${$t('pos.decrease')}: ${product.name}`"
                                @click="decreaseProduct(product)"
                            >
                                <Minus class="size-4" />
                            </Button>
                            <span class="text-sm font-medium tabular-nums">
                                {{ formatQuantity(inCart(product)) }}
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`${$t('pos.increase')}: ${product.name}`"
                                @click="increaseProduct(product)"
                            >
                                <Plus class="size-4" />
                            </Button>
                        </div>
                    </div>
                </div>
                <p
                    v-else-if="search.trim() !== ''"
                    class="rounded-md border p-3 text-sm text-muted-foreground"
                >
                    {{ $t('pos.no_results') }}
                </p>
                <p
                    v-else-if="category === TOP_SELLERS"
                    class="rounded-md border p-3 text-sm text-muted-foreground"
                >
                    {{ $t('pos.no_top_sellers') }}
                </p>
            </div>

            <div id="pos-cart" class="min-w-0 scroll-mt-4 space-y-4">
                <p
                    v-if="resumedNumber !== null"
                    class="rounded-md border border-primary/40 bg-primary/5 px-3 py-2 text-sm font-medium"
                >
                    {{ $t('pos.resumed_parked', { n: String(resumedNumber) }) }}
                </p>
                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-medium">
                            {{ $t('pos.customer') }}
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div
                            v-if="customer"
                            class="flex items-center justify-between text-sm"
                        >
                            <span class="min-w-0">
                                <span class="font-medium">{{
                                    customer.name
                                }}</span>
                                <span
                                    v-if="
                                        customer.credit_available_cents !== null
                                    "
                                    class="block text-xs text-muted-foreground"
                                >
                                    {{ $t('credit.available') }}:
                                    {{
                                        format(customer.credit_available_cents)
                                    }}
                                </span>
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="customer = null"
                            >
                                {{ $t('pos.remove') }}
                            </Button>
                        </div>
                        <template v-else>
                            <p class="text-sm text-muted-foreground">
                                {{ $t('pos.no_customer') }}
                            </p>
                            <Input
                                v-model="customerSearch"
                                type="search"
                                autocomplete="off"
                                :aria-label="$t('pos.customer_search')"
                                :placeholder="$t('pos.customer_search')"
                                @input="searchCustomers"
                            />
                            <ul
                                v-if="customerSearch.trim() !== ''"
                                class="divide-y rounded-md border text-sm"
                            >
                                <li
                                    v-for="found in customers ?? []"
                                    :key="found.id"
                                >
                                    <button
                                        type="button"
                                        class="w-full p-2 text-left hover:bg-muted"
                                        @click="selectCustomer(found)"
                                    >
                                        {{ found.name }}
                                    </button>
                                </li>
                            </ul>
                        </template>
                        <p
                            v-if="errors.customer_id"
                            class="text-sm text-red-600"
                        >
                            {{ errors.customer_id }}
                        </p>
                    </CardContent>
                </Card>

                <p
                    v-if="cart.length === 0"
                    class="rounded-md border p-6 text-center text-sm text-muted-foreground"
                >
                    {{ $t('pos.empty_cart') }}
                </p>

                <ul v-else class="space-y-2">
                    <li
                        v-for="(item, index) in cart"
                        :key="item.product.id"
                        class="grid gap-2 rounded-md border p-3"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div
                                class="flex min-w-0 flex-wrap items-center gap-2"
                            >
                                <span class="font-medium break-words">{{
                                    item.product.name
                                }}</span>
                                <Badge
                                    v-if="isLowStock(item)"
                                    variant="destructive"
                                >
                                    {{ $t('pos.low_stock') }}
                                </Badge>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="-mt-1 -mr-2 shrink-0"
                                :aria-label="
                                    $t('pos.remove_item', {
                                        name: item.product.name,
                                    })
                                "
                                @click="removeItem(index)"
                            >
                                {{ $t('pos.remove') }}
                            </Button>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="flex items-center">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    class="rounded-r-none"
                                    :aria-label="`${$t('pos.decrease')}: ${item.product.name}`"
                                    @click="stepQuantity(item, -1)"
                                >
                                    <Minus class="size-4" />
                                </Button>
                                <Input
                                    v-model="item.quantity"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    :step="quantityStep(item)"
                                    :aria-label="`${$t('pos.quantity')}: ${item.product.name}`"
                                    class="w-16 rounded-none border-x-0 text-center"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    class="rounded-l-none"
                                    :aria-label="`${$t('pos.increase')}: ${item.product.name}`"
                                    @click="stepQuantity(item, 1)"
                                >
                                    <Plus class="size-4" />
                                </Button>
                            </div>
                            <span class="text-sm text-muted-foreground">
                                ×
                                {{
                                    format(
                                        unitPrice(
                                            item,
                                            Math.round(
                                                Number(item.quantity) * 1000,
                                            ) || 0,
                                        ),
                                    )
                                }}
                                <Badge
                                    v-if="isWholesale(item)"
                                    variant="secondary"
                                    >{{ $t('pos.wholesale') }}</Badge
                                >
                            </span>
                            <span class="ml-auto text-lg font-semibold">{{
                                format(lineTotals(item).total)
                            }}</span>
                        </div>
                        <template v-if="canDiscount">
                            <div
                                v-if="showDiscount(item, index)"
                                class="flex flex-wrap items-center gap-2"
                            >
                                <Select
                                    v-model="item.discountType"
                                    @update:model-value="
                                        (value) =>
                                            (item.discountType =
                                                value as DiscountType)
                                    "
                                >
                                    <SelectTrigger
                                        class="w-16"
                                        :aria-label="`${$t('pos.discount_type')}: ${item.product.name}`"
                                    >
                                        <SelectValue>{{
                                            item.discountType === 'percent'
                                                ? $t('pos.discount_percent')
                                                : $t('pos.discount_amount')
                                        }}</SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="percent">{{
                                            $t('pos.discount_percent')
                                        }}</SelectItem>
                                        <SelectItem value="amount">{{
                                            $t('pos.discount_amount')
                                        }}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Input
                                    v-model="item.discountValue"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    step="0.01"
                                    :aria-label="`${$t('pos.discount')}: ${item.product.name}`"
                                    :placeholder="$t('pos.discount')"
                                    class="w-28"
                                />
                            </div>
                            <Button
                                v-else
                                type="button"
                                variant="link"
                                size="sm"
                                class="h-auto justify-self-start p-0 text-muted-foreground"
                                :aria-label="`${$t('pos.line_discount')}: ${item.product.name}`"
                                @click="openDiscounts.add(item.product.id)"
                            >
                                {{ $t('pos.line_discount') }}
                            </Button>
                        </template>
                        <p
                            v-for="key in [
                                `items.${index}.quantity`,
                                `items.${index}.product_id`,
                                `items.${index}.discount_value`,
                            ]"
                            v-show="errors[key]"
                            :key="key"
                            class="text-xs text-red-600"
                        >
                            {{ errors[key] }}
                        </p>
                        <p
                            v-if="lineProblem(item)"
                            class="text-xs text-red-600"
                        >
                            {{ lineProblem(item) }}
                        </p>
                    </li>
                </ul>

                <Card>
                    <CardContent class="space-y-2 pt-6">
                        <dl class="grid gap-1 text-sm">
                            <div class="flex justify-between">
                                <dt>{{ $t('pos.subtotal') }}</dt>
                                <dd>{{ format(totals.gross) }}</dd>
                            </div>
                            <div
                                v-if="totals.discount > 0"
                                class="flex justify-between"
                            >
                                <dt>{{ $t('pos.discount') }}</dt>
                                <dd>-{{ format(totals.discount) }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt>{{ $t('pos.tax') }}</dt>
                                <dd>{{ format(totals.tax) }}</dd>
                            </div>
                            <div
                                class="flex justify-between text-2xl font-semibold"
                            >
                                <dt>{{ $t('pos.total') }}</dt>
                                <dd>{{ format(totals.total) }}</dd>
                            </div>
                        </dl>
                        <p v-if="errors.items" class="text-sm text-red-600">
                            {{ errors.items }}
                        </p>
                        <div
                            v-if="canDiscount"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <Label for="sale-discount" class="text-sm">{{
                                $t('pos.sale_discount')
                            }}</Label>
                            <Select
                                :model-value="saleDiscount.type"
                                @update:model-value="
                                    (value) =>
                                        (saleDiscount.type =
                                            value as DiscountType)
                                "
                            >
                                <SelectTrigger
                                    class="w-16"
                                    :aria-label="$t('pos.discount_type')"
                                >
                                    <SelectValue>{{
                                        saleDiscount.type === 'percent'
                                            ? $t('pos.discount_percent')
                                            : $t('pos.discount_amount')
                                    }}</SelectValue>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="percent">{{
                                        $t('pos.discount_percent')
                                    }}</SelectItem>
                                    <SelectItem value="amount">{{
                                        $t('pos.discount_amount')
                                    }}</SelectItem>
                                </SelectContent>
                            </Select>
                            <Input
                                id="sale-discount"
                                v-model="saleDiscount.value"
                                type="number"
                                min="0"
                                step="0.01"
                                class="w-24"
                            />
                            <p
                                v-if="errors.discount_value"
                                class="w-full text-sm text-red-600"
                            >
                                {{ errors.discount_value }}
                            </p>
                            <p
                                v-if="totals.total < 0"
                                class="w-full text-sm text-red-600"
                            >
                                {{ $t('pos.discount_too_large') }}
                            </p>
                        </div>
                        <Button
                            type="button"
                            class="hidden w-full lg:inline-flex"
                            size="lg"
                            title="F4"
                            aria-keyshortcuts="F4"
                            :disabled="!canCharge"
                            @click="openCharge"
                        >
                            {{ $t('pos.charge') }}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            class="hidden w-full lg:inline-flex"
                            title="F8"
                            aria-keyshortcuts="F8"
                            :disabled="cart.length === 0"
                            @click="park"
                        >
                            {{ $t('pos.park') }}
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </div>

        <!-- Phones and tablets: total and charge button always visible. -->
        <div
            class="fixed inset-x-0 bottom-0 z-20 flex items-center justify-between gap-3 border-t bg-background p-3 lg:hidden"
        >
            <button
                type="button"
                class="min-w-0 rounded-md text-left outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                :aria-label="`${$t('pos.items_count', { count: String(cart.length) })}, ${$t('pos.total')} ${format(totals.total)}`"
                @click="scrollToCart"
            >
                <div class="text-xs text-muted-foreground">
                    {{ $t('pos.items_count', { count: String(cart.length) }) }}
                </div>
                <div class="truncate text-2xl font-semibold">
                    {{ format(totals.total) }}
                </div>
            </button>
            <Button
                type="button"
                variant="outline"
                size="lg"
                :disabled="cart.length === 0"
                @click="park"
            >
                {{ $t('pos.park') }}
            </Button>
            <Button
                type="button"
                size="lg"
                :disabled="!canCharge"
                @click="openCharge"
            >
                {{ $t('pos.charge') }}
            </Button>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent
                class="max-h-[90vh] overflow-y-auto"
                @open-auto-focus="focusTendered"
            >
                <DialogHeader>
                    <DialogTitle>{{ $t('pos.payment') }}</DialogTitle>
                    <DialogDescription>
                        {{ $t('pos.total') }}: {{ format(totals.total) }}
                    </DialogDescription>
                </DialogHeader>

                <!-- Enter in any field confirms the sale once it adds up. -->
                <form class="grid gap-4" @submit.prevent="submitPayment">
                    <div
                        v-for="(row, index) in payments"
                        :key="index"
                        class="grid gap-2 rounded-md border p-3"
                    >
                        <div class="grid gap-2 sm:grid-cols-2">
                            <div class="grid gap-1">
                                <Label :for="`payment-method-${index}`">{{
                                    $t('pos.method')
                                }}</Label>
                                <Select
                                    v-model="row.method"
                                    @update:model-value="
                                        (value) =>
                                            (row.method =
                                                value as PaymentMethod)
                                    "
                                >
                                    <SelectTrigger
                                        :id="`payment-method-${index}`"
                                        class="w-full"
                                        :aria-label="$t('pos.method')"
                                    >
                                        <SelectValue>{{
                                            $t(`payment_methods.${row.method}`)
                                        }}</SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="method in methods"
                                            :key="method"
                                            :value="method"
                                        >
                                            {{
                                                $t(`payment_methods.${method}`)
                                            }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="grid gap-1">
                                <Label :for="`payment-amount-${index}`">{{
                                    $t('pos.amount')
                                }}</Label>
                                <Input
                                    :id="`payment-amount-${index}`"
                                    v-model="row.amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                />
                            </div>
                        </div>
                        <div v-if="row.method === 'cash'" class="grid gap-1">
                            <Label :for="`payment-tendered-${index}`">{{
                                $t('pos.tendered')
                            }}</Label>
                            <Input
                                :id="`payment-tendered-${index}`"
                                v-model="row.tendered"
                                type="number"
                                min="0"
                                step="0.01"
                                :placeholder="row.amount"
                            />
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="row.tendered = row.amount"
                                >
                                    {{ $t('pos.exact') }}
                                </Button>
                                <Button
                                    v-for="bill in quickCash(row)"
                                    :key="bill"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    :aria-label="`${$t('pos.tendered')}: ${format(bill)}`"
                                    @click="
                                        row.tendered = (bill / 100).toFixed(2)
                                    "
                                >
                                    {{ format(bill) }}
                                </Button>
                            </div>
                        </div>
                        <div
                            v-else-if="row.method !== 'credit'"
                            class="grid gap-1"
                        >
                            <Label :for="`payment-reference-${index}`">{{
                                $t('pos.reference')
                            }}</Label>
                            <Input
                                :id="`payment-reference-${index}`"
                                v-model="row.reference"
                                maxlength="100"
                            />
                        </div>
                        <p
                            v-for="key in [
                                `payments.${index}.amount`,
                                `payments.${index}.tendered`,
                                `payments.${index}.reference`,
                                `payments.${index}.method`,
                            ]"
                            v-show="errors[key]"
                            :key="key"
                            class="text-sm text-red-600"
                        >
                            {{ errors[key] }}
                        </p>
                    </div>

                    <Button
                        v-if="payments.length > 0 && payments.length < 3"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addPayment"
                    >
                        {{ $t('pos.add_payment') }}
                    </Button>

                    <dl class="grid gap-1 text-sm">
                        <div class="flex justify-between">
                            <dt>{{ $t('pos.remaining') }}</dt>
                            <dd :class="remaining !== 0 ? 'text-red-600' : ''">
                                {{ format(remaining) }}
                            </dd>
                        </div>
                        <div
                            class="flex items-baseline justify-between text-2xl font-semibold"
                        >
                            <dt>{{ $t('pos.change') }}</dt>
                            <dd aria-live="polite">
                                {{ format(totalChange) }}
                            </dd>
                        </div>
                    </dl>

                    <p v-if="errors.payments" class="text-sm text-red-600">
                        {{ errors.payments }}
                    </p>
                    <p v-if="errors.items" class="text-sm text-red-600">
                        {{ errors.items }}
                    </p>

                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="secondary">
                                {{ $t('common.cancel') }}
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            :disabled="processing || remaining !== 0"
                        >
                            {{ $t('pos.confirm_sale') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="choosing !== null"
            @update:open="(value) => !value && (choosing = null)"
        >
            <DialogContent class="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{ choosing?.name }}</DialogTitle>
                    <DialogDescription>
                        {{ $t('pos.choose_variant') }}
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-2">
                    <Button
                        v-for="variant in choosing?.variants ?? []"
                        :key="variant.id"
                        type="button"
                        variant="outline"
                        class="h-auto justify-between gap-4 py-2 text-left"
                        @click="addToCart(variant)"
                    >
                        <span class="min-w-0 truncate">{{ variant.name }}</span>
                        <span class="shrink-0 text-right text-xs">
                            <span class="block text-sm font-medium">{{
                                format(variant.price_cents)
                            }}</span>
                            {{ $t('pos.stock') }}:
                            {{ formatQuantity(variant.stock) }}
                        </span>
                    </Button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
