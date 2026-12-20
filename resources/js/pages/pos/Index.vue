<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    CircleCheck,
    CircleHelp,
    Ellipsis,
    LayoutGrid,
    List,
    Minus,
    Plus,
    Printer,
    X,
} from '@lucide/vue';
import {
    HoverCardContent,
    HoverCardPortal,
    HoverCardRoot,
    HoverCardTrigger,
} from 'reka-ui';
import { useEventListener, useStorage } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import Swal from 'sweetalert2';
import { toast } from 'vue-sonner';
import PosController from '@/actions/App/Http/Controllers/PosController';
import SaleController from '@/actions/App/Http/Controllers/SaleController';
import Heading from '@/components/Heading.vue';
import ProductImage from '@/components/ProductImage.vue';
import ProductPickCard from '@/components/ProductPickCard.vue';
import RequiredNote from '@/components/RequiredNote.vue';
import { Badge } from '@/components/ui/badge';
import { useTabAccent } from '@/composables/useTabAccent';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import QuantityInput from '@/components/QuantityInput.vue';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { confirmDelete } from '@/lib/confirm';
import { formatDateTime } from '@/lib/date';
import { centsToInput, toCents, useFormatCents } from '@/lib/money';
import {
    formatQuantity,
    isWholeUnit,
    stepFor,
    toThousandths,
} from '@/lib/quantity';
import { lineTotals, saleTotals, unitPrice } from '@/lib/sale';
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
    priceCheck?: PosProduct[];
    outOfStock: 'warn' | 'block';
    discountAuthorizedBy: string | null;
    supervisors?: { id: string; name: string }[];
    receiptPrint: 'ask' | 'always' | 'never';
}>();

const page = usePage();
const tabAccent = useTabAccent();

const format = useFormatCents();

const METHODS: PaymentMethod[] = ['cash', 'card', 'transfer'];

const searchInput = ref<InstanceType<typeof Input> | null>(null);
const search = ref('');
const category = ref('');
// Same key as PosController::TOP_SELLERS.
const TOP_SELLERS = 'top';
const cart = ref<CartItem[]>([]);
// Newest line on top; index stays the cart's, which errors and removal use.
const cartView = computed(() =>
    cart.value.map((item, index) => ({ item, index })).reverse(),
);
const lastAddedId = ref<string | null>(null);
// Grid or list of products, remembered per device.
const productView = useStorage<'grid' | 'list'>('pos.product_view', 'grid');
const shortcutsOpen = ref(false);
const taxBreakdownOpen = ref(false);
// Basis points to a label: 1600 -> "16 %".
const taxRateLabel = (rate: number) => `${rate / 100} %`;
// What the line would cost at the list price, before wholesale and its discount.
const listTotal = (item: CartItem) =>
    Math.round(
        (item.product.price_cents * (toThousandths(item.quantity) || 0)) / 1000,
    );
// Whole pieces in the cart (thousandths, like every quantity), for counting bags; bulk lines are left out.
const pieces = computed(() =>
    cart.value
        .filter((item) => isWholeUnit(item.product.unit))
        .reduce((sum, item) => sum + (toThousandths(item.quantity) || 0), 0),
);
// The sale discount stays folded until asked for, used or rejected, like a line's.
const saleDiscountOpen = ref(false);
const showSaleDiscount = computed(
    () =>
        saleDiscountOpen.value ||
        saleDiscount.value.value !== '' ||
        Boolean(errors.value.discount_value),
);
let lastAddedTimer: ReturnType<typeof setTimeout> | undefined;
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

// "6*" before a code adds 6 at once (decimals for bulk units): the usual multiplier of a counter.
const parseSearch = (text: string): { quantity: number; term: string } => {
    const match = /^(\d+(?:\.\d{1,3})?)\*(.*)$/.exec(text.trim());

    return match
        ? { quantity: Number(match[1]), term: match[2].trim() }
        : { quantity: 1, term: text.trim() };
};

const runSearch = (onDone?: () => void, allCategories = false) => {
    router.reload({
        only: ['results', 'categories'],
        data: {
            search: parseSearch(search.value).term,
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

    const { quantity, term: code } = parseSearch(search.value);

    if (code === '') {
        return;
    }

    if (!(quantity > 0)) {
        toast.error(trans('pos.invalid_amount'));
        clearSearch();

        return;
    }

    // The scanned product may sit outside the selected category, so look in all of them.
    runSearch(() => {
        const exact = props.results.filter((product) => isExact(product, code));

        if (exact.length === 1) {
            addToCart(exact[0], quantity);
        } else {
            runSearch();
        }
    }, true);
};

// A product with variants opens a chooser; the variant is what goes in the cart.
const choosing = ref<PosProduct | null>(null);
// Quantity typed with the multiplier, kept while the variant is chosen.
const choosingQuantity = ref(1);

const putInCart = (product: PosProduct, quantity: number) => {
    lastAddedId.value = product.id;
    clearTimeout(lastAddedTimer);
    lastAddedTimer = setTimeout(() => (lastAddedId.value = null), 1500);
    const existing = cart.value.find((item) => item.product.id === product.id);

    if (existing) {
        existing.quantity = String(
            Math.round((Number(existing.quantity) + quantity) * 1000) / 1000,
        );
    } else {
        cart.value.push({
            product,
            quantity: String(quantity),
            discountType: 'percent',
            discountValue: '',
        });
    }
};

// A card tapped after typing "6*name" takes the 6 too.
const addToCart = (
    product: PosProduct,
    quantity = parseSearch(search.value).quantity,
) => {
    if (product.variants?.length) {
        choosing.value = product;
        choosingQuantity.value = quantity;

        return;
    }

    choosing.value = null;

    if (isWholeUnit(product.unit) && !Number.isInteger(quantity)) {
        toast.error(trans('pos.whole_quantity'));
        clearSearch();
        focusSearch();

        return;
    }

    // What the cart would hold against the store's stock (kits count as many as their components allow).
    if (toThousandths(quantity) + inCart(product) > product.stock) {
        const message = trans('pos.out_of_stock', { name: product.name });

        if (props.outOfStock === 'block') {
            toast.error(message, { id: 'pos-stock' });
        } else {
            toast.warning(message, {
                id: 'pos-stock',
                // Long enough to reach the button while the customer waits.
                duration: 8000,
                action: {
                    label: trans('pos.add_anyway'),
                    onClick: () => {
                        putInCart(product, quantity);
                        focusSearch();
                    },
                },
            });
        }

        clearSearch();
        focusSearch();

        return;
    }

    putInCart(product, quantity);

    // On phones and tablets the cart is out of sight: confirm the tap.
    if (window.matchMedia('(max-width: 1023px)').matches) {
        toast.success(trans('pos.added', { name: product.name }), {
            id: 'pos-added',
            duration: 1500,
            // Bottom toasts would cover the total and the charge button.
            position: 'top-center',
        });
    }

    clearSearch();
    focusSearch();
};

// An empty search already lists the right products: no reload per tap.
function clearSearch() {
    if (search.value !== '') {
        search.value = '';
        runSearch();
    }
}

const removeItem = (index: number) => {
    cart.value.splice(index, 1);
    focusSearch();
};

const quantityStep = (item: CartItem) => stepFor(item.product.unit);

// Units of a product in the cart, in thousandths; a parent counts its variants.
// Thousandths in the cart per product id, built once per cart change instead of per card.
const cartQuantities = computed(() => {
    const quantities = new Map<string, number>();

    for (const item of cart.value) {
        quantities.set(
            item.product.id,
            (quantities.get(item.product.id) ?? 0) +
                toThousandths(item.quantity),
        );
    }

    return quantities;
});

const inCart = (product: PosProduct): number =>
    (product.variants?.length ? product.variants : [product]).reduce(
        (sum, item) => sum + (cartQuantities.value.get(item.id) ?? 0),
        0,
    );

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
// A line that leaves the cart (removed, sold, parked) forgets it was opened.
watch(
    () => cart.value.map((item) => item.product.id),
    (ids) => {
        for (const id of openDiscounts.value) {
            if (!ids.includes(id)) {
                openDiscounts.value.delete(id);
            }
        }
    },
);
const showDiscount = (item: CartItem, index: number) =>
    openDiscounts.value.has(item.product.id) ||
    item.discountValue !== '' ||
    Boolean(errors.value[`items.${index}.discount_value`]);

const isLowStock = (item: CartItem) =>
    toThousandths(item.quantity) > item.product.stock;

const saleDiscount = ref<SaleDiscount>({ type: 'percent', value: '' });

const totals = computed(() =>
    saleTotals(cart.value, props.canDiscount ? saleDiscount.value : null),
);

// The server rejects these too; flagging them here keeps the cashier from a failed charge.
const lineProblem = (item: CartItem): string | null => {
    if (!(Number(item.quantity) > 0)) {
        return trans('pos.invalid_amount');
    }

    if (lineTotals(item).total < 0) {
        return trans('pos.discount_too_large');
    }

    // shortcut: a kit plus loose units of its components is only caught by the server, the cart does not know the recipe.
    return props.outOfStock === 'block' && isLowStock(item)
        ? trans('pos.out_of_stock', { name: item.product.name })
        : null;
};

const canCharge = computed(
    () =>
        cart.value.length > 0 &&
        totals.value.total >= 0 &&
        cart.value.every((item) => lineProblem(item) === null),
);

const isWholesale = (item: CartItem) => {
    const quantity = toThousandths(item.quantity) || 0;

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
    saleDiscountOpen.value = false;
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
const clearCart = async () => {
    if (
        await confirmDelete(
            trans('pos.clear_cart'),
            trans('pos.clear_cart_confirm'),
            trans('pos.clear_cart'),
        )
    ) {
        cart.value = [];
        errors.value = {};
        focusSearch();
    }
};

const discardCurrent = async () => {
    if (await confirmDiscard()) {
        cart.value = [];
        customer.value = null;
        saleDiscount.value = { type: 'percent', value: '' };
        saleDiscountOpen.value = false;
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
                      amount: centsToInput(totals.value.total),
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

// Price check (F6): looks a product up without adding it.
const priceOpen = ref(false);
const priceCode = ref('');
// Results of an earlier check stay in the props: show them only after a check in this opening.
const priceChecked = ref(false);
// Each opening gets a number, so a late answer from an earlier one is ignored.
let priceOpening = 0;

const openPriceCheck = () => {
    priceOpening++;
    priceCode.value = '';
    priceChecked.value = false;
    priceOpen.value = true;
};

// The code stays selected so the next scan replaces it.
const runPriceCheck = (event: KeyboardEvent) => {
    const field = event.target as HTMLInputElement;
    const code = priceCode.value.trim();
    const opening = priceOpening;

    if (code !== '') {
        router.reload({
            only: ['priceCheck'],
            data: { price_check: code },
            onSuccess: () => {
                if (opening === priceOpening && priceOpen.value) {
                    priceChecked.value = true;
                    field.select();
                }
            },
        });
    }
};

// SweetAlert confirmations (discarding a sale) count too.
// Prints the receipt PDF from a hidden frame so no tab opens. Phones download a PDF in a frame, so they get a tab.
const printReceipt = (id: string) => {
    const url = SaleController.receipt.url(id);

    if (isTouch) {
        window.open(url, '_blank', 'noopener');

        return;
    }

    document.getElementById('receipt-frame')?.remove();
    const frame = document.createElement('iframe');
    frame.id = 'receipt-frame';
    frame.title = trans('sales.print_receipt');
    frame.className = 'fixed right-0 bottom-0 size-0 border-0';
    frame.src = url;
    frame.onload = () => {
        try {
            frame.contentWindow?.focus();
            frame.contentWindow?.print();
        } catch {
            window.open(url, '_blank', 'noopener');
        }
    };
    document.body.appendChild(frame);
    toast.info(trans('pos.printing'), { id: 'pos-printing', duration: 2000 });
};

// After charging: the change in large type, P prints and Enter starts the next sale.
const doneOpen = ref(false);

watch(
    () => props.lastSale?.id,
    (id) => {
        if (!id) {
            return;
        }

        doneOpen.value = true;

        if (props.receiptPrint === 'always') {
            printReceipt(id);
        }
    },
    { immediate: true },
);

// The dialog focuses its first button (Print); Enter must start the next sale instead.
const newSaleButton = ref<InstanceType<typeof Button> | null>(null);

const focusNewSale = (event: Event) => {
    event.preventDefault();
    (newSaleButton.value?.$el as HTMLElement | undefined)?.focus();
};

const newSale = () => {
    doneOpen.value = false;
    focusSearch();
};

const onDoneKey = (event: KeyboardEvent) => {
    if (
        (event.key === 'p' || event.key === 'P') &&
        props.lastSale &&
        props.receiptPrint !== 'never'
    ) {
        event.preventDefault();
        printReceipt(props.lastSale.id);
    }
};

// Supervisor PIN: lets a cashier without the permission give discounts on the next sale.
const authOpen = ref(false);
const authSupervisor = ref('');
const authPin = ref('');
const authErrors = ref<Record<string, string>>({});
const authProcessing = ref(false);

const openAuthorization = () => {
    authSupervisor.value = '';
    authPin.value = '';
    authErrors.value = {};
    authOpen.value = true;
    router.reload({ only: ['supervisors'] });
};

const supervisorName = computed(
    () =>
        props.supervisors?.find((item) => item.id === authSupervisor.value)
            ?.name ?? '',
);

const submitAuthorization = () => {
    if (authSupervisor.value === '') {
        authErrors.value = { supervisor_id: trans('pos.choose_supervisor') };

        return;
    }

    router.post(
        PosController.authorizeDiscount.url(),
        { supervisor_id: authSupervisor.value, pin: authPin.value },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => (authProcessing.value = true),
            onFinish: () => (authProcessing.value = false),
            onError: (bag) => {
                authErrors.value = bag;
                authPin.value = '';
            },
            onSuccess: () => {
                authOpen.value = false;
                focusSearch();
            },
        },
    );
};

const anyDialog = () =>
    dialogOpen.value ||
    doneOpen.value ||
    authOpen.value ||
    priceOpen.value ||
    choosing.value !== null ||
    Swal.isVisible();

// Typing in a field keeps its keys; the empty search box lets the cart keys through.
const isTyping = (target: EventTarget | null) => {
    if (!(target instanceof HTMLElement)) {
        return false;
    }

    if (target === searchInput.value?.$el) {
        return search.value !== '';
    }

    return (
        target.isContentEditable ||
        /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName)
    );
};

// F2 search, F4 charge, F6 price, F8 park, F9 last receipt; Delete and +/- act on the last cart line.
useEventListener(window, 'keydown', (event: KeyboardEvent) => {
    if (anyDialog()) {
        return;
    }

    const last = cart.value.at(-1);

    if (event.key === 'F2') {
        event.preventDefault();
        focusSearch();
    } else if (event.key === 'F4' && canCharge.value) {
        event.preventDefault();
        openCharge();
    } else if (event.key === 'F6') {
        event.preventDefault();
        openPriceCheck();
    } else if (event.key === 'F8') {
        event.preventDefault();
        park();
    } else if (event.key === 'F9' && props.lastSale && !event.repeat) {
        event.preventDefault();
        printReceipt(props.lastSale.id);
    } else if (
        last &&
        !isTyping(event.target) &&
        !event.ctrlKey &&
        !event.metaKey &&
        !event.altKey
    ) {
        if (event.key === 'Delete') {
            event.preventDefault();
            removeItem(cart.value.length - 1);
        } else if (event.key === '+' || event.key === '-') {
            event.preventDefault();
            stepQuantity(last, event.key === '+' ? 1 : -1);
        }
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
        amount: centsToInput(Math.max(remaining.value, 0)),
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
                saleDiscountOpen.value = false;
                dialogOpen.value = false;
                focusSearch();
            },
        },
    );
};
</script>

<template>
    <Head :title="$t('pos.title')" />

    <div
        class="flex h-full min-w-0 flex-1 flex-col gap-4 p-4 pb-28 lg:h-[calc(100svh-1rem)] lg:flex-none lg:pb-4"
    >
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

        <div
            v-if="lastSale"
            class="flex flex-wrap items-center gap-x-6 gap-y-1 rounded-md border px-3 py-1.5 text-sm"
        >
            <span class="font-medium"
                >{{ $t('pos.last_sale') }}: {{ lastSale.receipt_number }}</span
            >
            <span
                >{{ $t('pos.total') }}:
                <strong>{{ format(lastSale.total_cents) }}</strong></span
            >
            <span
                >{{ $t('pos.change') }}:
                <strong>{{ format(lastSale.change_cents) }}</strong></span
            >
            <Button
                type="button"
                variant="outline"
                size="sm"
                title="F9"
                aria-keyshortcuts="F9"
                @click="printReceipt(lastSale.id)"
            >
                {{ $t('sales.print_receipt') }}
            </Button>
        </div>

        <div
            class="grid min-w-0 flex-1 gap-4 lg:min-h-0 lg:grid-cols-3 lg:grid-rows-[minmax(0,1fr)]"
        >
            <div
                class="min-w-0 space-y-4 lg:col-span-2 lg:flex lg:min-h-0 lg:flex-col lg:gap-3 lg:space-y-0"
            >
                <div class="flex gap-2">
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
                    <div
                        class="flex shrink-0 rounded-md border"
                        role="group"
                        :aria-label="$t('pos.view')"
                    >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="rounded-r-none"
                            :class="{ 'bg-muted': productView === 'grid' }"
                            :aria-pressed="productView === 'grid'"
                            :aria-label="$t('pos.view_grid')"
                            :title="$t('pos.view_grid')"
                            @click="productView = 'grid'"
                        >
                            <LayoutGrid class="size-4" aria-hidden="true" />
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="rounded-l-none"
                            :class="{ 'bg-muted': productView === 'list' }"
                            :aria-pressed="productView === 'list'"
                            :aria-label="$t('pos.view_list')"
                            :title="$t('pos.view_list')"
                            @click="productView = 'list'"
                        >
                            <List class="size-4" aria-hidden="true" />
                        </Button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        class="hidden shrink-0 lg:inline-flex"
                        :aria-expanded="shortcutsOpen"
                        aria-controls="pos-shortcuts"
                        @click="shortcutsOpen = !shortcutsOpen"
                    >
                        <CircleHelp class="size-4" aria-hidden="true" />
                        {{ $t('pos.shortcuts') }}
                    </Button>
                </div>
                <p
                    v-show="shortcutsOpen"
                    id="pos-shortcuts"
                    class="text-xs text-muted-foreground"
                >
                    {{ $t('pos.shortcuts_hint') }}
                </p>

                <div
                    v-bind="tabAccent"
                    class="scroll-top flex gap-2 overflow-x-auto pt-1"
                >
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

                <ul
                    v-if="results.length > 0 && productView === 'list'"
                    class="divide-y rounded-md border lg:min-h-0 lg:flex-1 lg:overflow-y-auto"
                >
                    <li
                        v-for="product in results"
                        :key="product.id"
                        class="flex items-center"
                    >
                        <button
                            type="button"
                            class="flex min-w-0 flex-1 items-center gap-3 p-2 text-left text-sm transition-colors outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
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
                            <div
                                class="size-9 shrink-0 overflow-hidden rounded-md border"
                            >
                                <ProductImage :src="product.image_url" alt="" />
                            </div>
                            <span class="min-w-0 flex-1 truncate font-medium">{{
                                product.name
                            }}</span>
                            <span
                                v-if="product.variants?.length"
                                class="shrink-0 text-muted-foreground"
                                >{{
                                    $t('pos.variant_count', {
                                        count: String(product.variants.length),
                                    })
                                }}</span
                            >
                            <span
                                v-else
                                class="shrink-0"
                                :class="
                                    product.stock <= 0
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'
                                "
                                >{{ $t('pos.stock') }}:
                                {{ formatQuantity(product.stock) }}</span
                            >
                            <span
                                class="w-20 shrink-0 text-right font-semibold tabular-nums"
                                >{{ format(product.price_cents) }}</span
                            >
                        </button>
                        <div
                            v-if="!product.variants?.length"
                            class="flex shrink-0 items-center pr-1"
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :disabled="inCart(product) === 0"
                                :aria-label="`${$t('common.decrease')}: ${product.name}`"
                                @click="decreaseProduct(product)"
                            >
                                <Minus class="size-4" aria-hidden="true" />
                            </Button>
                            <span
                                class="w-8 text-center text-sm font-medium tabular-nums"
                                >{{ formatQuantity(inCart(product)) }}</span
                            >
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`${$t('common.increase')}: ${product.name}`"
                                @click="addToCart(product)"
                            >
                                <Plus class="size-4" aria-hidden="true" />
                            </Button>
                        </div>
                    </li>
                </ul>
                <div
                    v-else-if="results.length > 0"
                    class="grid auto-rows-max grid-cols-3 content-start gap-2 sm:grid-cols-4 lg:min-h-0 lg:flex-1 lg:overflow-y-auto lg:pr-2 xl:grid-cols-5"
                >
                    <ProductPickCard
                        v-for="product in results"
                        :key="product.id"
                        :name="product.name"
                        :image-url="product.image_url"
                        :count="inCart(product)"
                        :controls="!product.variants?.length"
                        :label="
                            product.variants?.length
                                ? $t('pos.variants_of', {
                                      name: product.name,
                                      count: String(product.variants.length),
                                  })
                                : $t('pos.add_product', {
                                      name: product.name,
                                      price: format(product.price_cents),
                                      stock: formatQuantity(product.stock),
                                  })
                        "
                        @add="addToCart(product)"
                        @decrease="decreaseProduct(product)"
                    >
                        <div class="text-sm font-semibold">
                            {{ format(product.price_cents) }}
                        </div>
                        <div
                            v-if="product.variants?.length"
                            class="truncate text-muted-foreground"
                        >
                            {{
                                $t('pos.variant_count', {
                                    count: String(product.variants.length),
                                })
                            }}
                        </div>
                        <div
                            v-else
                            class="truncate"
                            :class="
                                product.stock <= 0
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                        >
                            {{ $t('pos.stock') }}:
                            {{ formatQuantity(product.stock) }}
                        </div>
                    </ProductPickCard>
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

            <div
                id="pos-cart"
                class="min-w-0 scroll-mt-4 space-y-4 lg:flex lg:min-h-0 lg:flex-col lg:gap-3 lg:space-y-0 [&>*]:shrink-0 [&>ul]:shrink"
            >
                <p
                    v-if="resumedNumber !== null"
                    class="rounded-md border border-primary/40 bg-primary/5 px-3 py-2 text-sm font-medium"
                >
                    {{ $t('pos.resumed_parked', { n: String(resumedNumber) }) }}
                </p>
                <Card class="py-3">
                    <CardContent class="space-y-2 px-3">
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
                            <Input
                                v-model="customerSearch"
                                type="search"
                                autocomplete="off"
                                :aria-label="$t('pos.customer_search')"
                                :placeholder="`${$t('pos.customer')}: ${$t('pos.customer_search')}`"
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

                <div
                    v-if="cart.length > 0"
                    class="flex items-center justify-between gap-2 text-sm"
                >
                    <span class="text-muted-foreground">
                        {{
                            $t('pos.cart_lines', {
                                count: String(cart.length),
                            })
                        }}<template v-if="pieces > 0">
                            ·
                            {{
                                $t('pos.cart_pieces', {
                                    count: formatQuantity(pieces),
                                })
                            }}</template
                        >
                    </span>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-7"
                        @click="clearCart"
                    >
                        {{ $t('pos.clear_cart') }}
                    </Button>
                </div>
                <ul
                    v-if="cart.length > 0"
                    class="divide-y overflow-x-hidden rounded-md border lg:min-h-0 lg:flex-1 lg:overflow-y-auto"
                >
                    <li
                        v-for="{ item, index } in cartView"
                        :key="item.product.id"
                        class="grid gap-2 p-2 transition-colors duration-700"
                        :class="{
                            'bg-primary/10': item.product.id === lastAddedId,
                        }"
                    >
                        <div class="flex items-center gap-2">
                            <div
                                class="size-9 shrink-0 overflow-hidden rounded-md border"
                            >
                                <ProductImage
                                    :src="item.product.image_url"
                                    alt=""
                                />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">
                                    {{ item.product.name }}
                                </div>
                                <div
                                    class="flex flex-wrap items-center gap-x-1 text-xs text-muted-foreground"
                                >
                                    ×
                                    {{
                                        format(
                                            unitPrice(
                                                item,
                                                Math.round(
                                                    Number(item.quantity) *
                                                        1000,
                                                ) || 0,
                                            ),
                                        )
                                    }}
                                    <s v-if="isWholesale(item)">{{
                                        format(item.product.price_cents)
                                    }}</s>
                                    <span v-if="isWholesale(item)"
                                        >· {{ $t('pos.wholesale') }}</span
                                    >
                                    <span v-if="lineTotals(item).discount > 0"
                                        >·
                                        {{
                                            $t('pos.line_discount_amount', {
                                                amount: format(
                                                    lineTotals(item).discount,
                                                ),
                                            })
                                        }}</span
                                    >
                                    <span
                                        >·
                                        {{
                                            $t('pos.line_tax', {
                                                rate: taxRateLabel(
                                                    item.product.tax_rate,
                                                ),
                                            })
                                        }}</span
                                    >
                                    <span
                                        v-if="isLowStock(item)"
                                        class="font-medium text-destructive"
                                        >· {{ $t('pos.low_stock') }}</span
                                    >
                                </div>
                            </div>
                            <span class="shrink-0 text-right tabular-nums">
                                <s
                                    v-if="
                                        listTotal(item) > lineTotals(item).total
                                    "
                                    class="block text-xs text-muted-foreground"
                                    >{{ format(listTotal(item)) }}</s
                                >
                                <span class="font-semibold">{{
                                    format(lineTotals(item).total)
                                }}</span>
                            </span>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon-sm"
                                        class="shrink-0"
                                        :aria-label="
                                            $t('pos.line_actions', {
                                                name: item.product.name,
                                            })
                                        "
                                    >
                                        <Ellipsis
                                            class="size-4"
                                            aria-hidden="true"
                                        />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        v-if="canDiscount"
                                        @select="
                                            openDiscounts.add(item.product.id)
                                        "
                                    >
                                        {{ $t('pos.line_discount') }}
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        variant="destructive"
                                        @select="removeItem(index)"
                                    >
                                        {{ $t('pos.remove') }}
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                        <QuantityInput
                            v-model="item.quantity"
                            class="ml-11 w-36"
                            :min="1"
                            :step="quantityStep(item)"
                            :label="item.product.name"
                            :aria-label="`${$t('pos.quantity')}: ${item.product.name}`"
                        />
                        <div
                            v-if="canDiscount && showDiscount(item, index)"
                            class="flex flex-wrap items-center gap-2 pl-11"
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
                        <p
                            v-for="key in [
                                `items.${index}.quantity`,
                                `items.${index}.product_id`,
                                `items.${index}.discount_value`,
                            ]"
                            v-show="errors[key]"
                            :key="key"
                            class="pl-11 text-xs text-red-600"
                        >
                            {{ errors[key] }}
                        </p>
                        <p
                            v-if="lineProblem(item)"
                            class="pl-11 text-xs text-red-600"
                        >
                            {{ lineProblem(item) }}
                        </p>
                    </li>
                </ul>

                <Card class="py-3">
                    <CardContent class="space-y-2 px-3">
                        <dl class="grid gap-0.5 text-sm">
                            <div
                                v-if="totals.savings > 0"
                                class="flex justify-between text-green-700 dark:text-green-400"
                            >
                                <dt>{{ $t('pos.savings') }}</dt>
                                <dd>-{{ format(totals.savings) }}</dd>
                            </div>
                            <div
                                class="flex justify-between text-muted-foreground"
                            >
                                <dt>{{ $t('pos.subtotal_before_tax') }}</dt>
                                <dd>{{ format(totals.total - totals.tax) }}</dd>
                            </div>
                            <div
                                class="flex justify-between text-muted-foreground"
                            >
                                <dt class="flex items-center gap-2">
                                    {{ $t('pos.tax_total') }}
                                    <Button
                                        v-if="totals.taxes.length > 0"
                                        type="button"
                                        variant="link"
                                        size="sm"
                                        class="h-auto p-0 text-xs"
                                        :aria-expanded="taxBreakdownOpen"
                                        aria-controls="pos-tax-breakdown"
                                        @click="
                                            taxBreakdownOpen = !taxBreakdownOpen
                                        "
                                    >
                                        {{
                                            taxBreakdownOpen
                                                ? $t('pos.tax_breakdown_hide')
                                                : $t('pos.tax_breakdown_show')
                                        }}
                                    </Button>
                                </dt>
                                <dd>{{ format(totals.tax) }}</dd>
                            </div>
                            <div
                                v-show="taxBreakdownOpen"
                                id="pos-tax-breakdown"
                                class="grid gap-0.5 pl-3 text-xs text-muted-foreground"
                            >
                                <div
                                    v-for="row in totals.taxes"
                                    :key="row.rate"
                                    class="flex justify-between"
                                >
                                    <dt>
                                        {{
                                            $t('pos.tax_base', {
                                                rate: taxRateLabel(row.rate),
                                                amount: format(row.base),
                                            })
                                        }}
                                    </dt>
                                    <dd>{{ format(row.tax) }}</dd>
                                </div>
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
                        <p
                            v-if="discountAuthorizedBy"
                            class="text-sm text-muted-foreground"
                        >
                            {{
                                $t('pos.authorized_by', {
                                    name: discountAuthorizedBy,
                                })
                            }}
                        </p>
                        <Button
                            v-if="!canDiscount && cart.length > 0"
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="openAuthorization"
                        >
                            {{ $t('pos.request_authorization') }}
                        </Button>
                        <Button
                            v-if="canDiscount && !showSaleDiscount"
                            type="button"
                            variant="link"
                            size="sm"
                            class="h-auto p-0 text-muted-foreground"
                            @click="saleDiscountOpen = true"
                        >
                            {{ $t('pos.sale_discount') }}
                        </Button>
                        <div
                            v-if="canDiscount && showSaleDiscount"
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
                        <div class="hidden gap-2 lg:flex">
                            <Button
                                type="button"
                                variant="outline"
                                size="lg"
                                class="flex-1"
                                title="F8"
                                aria-keyshortcuts="F8"
                                :disabled="cart.length === 0"
                                @click="park"
                            >
                                {{ $t('pos.park') }}
                            </Button>
                            <Button
                                type="button"
                                size="lg"
                                class="flex-[2]"
                                title="F4"
                                aria-keyshortcuts="F4"
                                :disabled="!canCharge"
                                @click="openCharge"
                            >
                                {{ $t('pos.charge') }}
                                {{ format(totals.total) }}
                            </Button>
                        </div>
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
                {{ $t('pos.charge') }} {{ format(totals.total) }}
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
                                    @click="row.tendered = centsToInput(bill)"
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
                        @click="addToCart(variant, choosingQuantity)"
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

        <Dialog :open="doneOpen" @update:open="(value) => !value && newSale()">
            <DialogContent
                v-if="lastSale"
                class="text-center sm:max-w-sm"
                @keydown="onDoneKey"
                @open-auto-focus="focusNewSale"
            >
                <DialogHeader class="items-center sm:text-center">
                    <CircleCheck
                        class="size-10 text-green-600 dark:text-green-400"
                        aria-hidden="true"
                    />
                    <DialogTitle>{{
                        $t('pos.sale_done', {
                            receipt: lastSale.receipt_number,
                        })
                    }}</DialogTitle>
                    <DialogDescription>
                        {{ $t('pos.total') }}:
                        {{ format(lastSale.total_cents) }}
                    </DialogDescription>
                </DialogHeader>
                <div>
                    <div class="text-sm text-muted-foreground">
                        {{ $t('pos.change') }}
                    </div>
                    <div class="text-5xl font-semibold tabular-nums">
                        {{ format(lastSale.change_cents) }}
                    </div>
                </div>
                <div class="grid gap-2">
                    <Button
                        v-if="receiptPrint !== 'never'"
                        type="button"
                        variant="outline"
                        aria-keyshortcuts="P"
                        @click="printReceipt(lastSale.id)"
                    >
                        <Printer aria-hidden="true" />
                        {{
                            receiptPrint === 'always'
                                ? $t('pos.reprint')
                                : $t('pos.print')
                        }}
                        <kbd class="ml-1 text-xs text-muted-foreground">P</kbd>
                    </Button>
                    <Button
                        ref="newSaleButton"
                        type="button"
                        size="lg"
                        aria-keyshortcuts="Enter"
                        @click="newSale"
                    >
                        {{ $t('pos.new_sale') }}
                        <kbd class="ml-1 text-xs opacity-80">Enter</kbd>
                    </Button>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="authOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        $t('pos.request_authorization')
                    }}</DialogTitle>
                    <DialogDescription>
                        {{ $t('pos.authorization_help') }}
                    </DialogDescription>
                </DialogHeader>
                <form class="grid gap-4" @submit.prevent="submitAuthorization">
                    <RequiredNote />
                    <p
                        v-if="supervisors && supervisors.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ $t('pos.no_supervisors') }}
                    </p>
                    <div class="grid gap-2">
                        <Label for="auth-supervisor" required>{{
                            $t('pos.supervisor')
                        }}</Label>
                        <Select v-model="authSupervisor">
                            <SelectTrigger id="auth-supervisor" class="w-full">
                                <SelectValue
                                    :placeholder="$t('pos.choose_supervisor')"
                                    >{{ supervisorName }}</SelectValue
                                >
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="supervisor in supervisors ?? []"
                                    :key="supervisor.id"
                                    :value="supervisor.id"
                                >
                                    {{ supervisor.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p
                            v-if="authErrors.supervisor_id"
                            class="text-sm text-red-600"
                        >
                            {{ authErrors.supervisor_id }}
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="auth-pin" required>{{
                            $t('pin.pin')
                        }}</Label>
                        <Input
                            id="auth-pin"
                            v-model="authPin"
                            type="password"
                            inputmode="numeric"
                            autocomplete="off"
                            maxlength="6"
                            required
                        />
                        <p v-if="authErrors.pin" class="text-sm text-red-600">
                            {{ authErrors.pin }}
                        </p>
                    </div>
                    <DialogFooter class="gap-2">
                        <DialogClose as-child>
                            <Button type="button" variant="outline">{{
                                $t('common.cancel')
                            }}</Button>
                        </DialogClose>
                        <Button type="submit" :disabled="authProcessing">{{
                            $t('pos.authorize')
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="priceOpen">
            <DialogContent class="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{ $t('pos.price_check') }}</DialogTitle>
                    <DialogDescription>
                        {{ $t('pos.price_check_help') }}
                    </DialogDescription>
                </DialogHeader>
                <Input
                    v-model="priceCode"
                    type="search"
                    autocomplete="off"
                    :aria-label="$t('pos.search_label')"
                    :placeholder="$t('pos.search_placeholder')"
                    @keydown.enter.prevent="runPriceCheck"
                />
                <ul
                    v-if="priceChecked && priceCheck?.length"
                    class="grid gap-2"
                    aria-live="polite"
                >
                    <li
                        v-for="product in priceCheck"
                        :key="product.id"
                        class="flex items-center justify-between gap-4 rounded-md border p-3"
                    >
                        <span class="min-w-0">
                            <span class="block font-medium">{{
                                product.name
                            }}</span>
                            <span
                                class="text-sm"
                                :class="
                                    product.stock <= 0
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'
                                "
                            >
                                {{ $t('pos.stock') }}:
                                {{ formatQuantity(product.stock) }}
                                · {{ $t(`units.${product.unit}`) }}
                            </span>
                        </span>
                        <span class="shrink-0 text-lg font-semibold">{{
                            format(product.price_cents)
                        }}</span>
                    </li>
                </ul>
                <p
                    v-else-if="priceChecked"
                    class="text-sm text-muted-foreground"
                    aria-live="polite"
                >
                    {{ $t('pos.no_results') }}
                </p>
            </DialogContent>
        </Dialog>
    </div>
</template>
