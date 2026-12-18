import type { SaleDiscount } from '@/lib/sale';
export type RegisterOption = {
    id: string;
    label: string;
};

export type OpenSession = {
    id: string;
    register: string;
    user: string;
    opened_at: string;
};

export type RegisterOpeningDetail = {
    id: string;
    register: string;
    store: string;
    user: string;
    opened_at: string;
    opening_float_cents: number;
};

export type RegisterSummary = {
    sales_count: number;
    sales_total_cents: number;
    cash_total_cents: number;
    card_total_cents: number;
    transfer_total_cents: number;
    credit_total_cents: number;
    opening_float_cents: number;
    cash_in_cents: number;
    cash_out_cents: number;
    refunds_cents: number;
    credit_payments_cents: number;
    expected_cash_cents: number;
};

export type CashMovement = {
    id: string;
    type: 'in' | 'out';
    amount_cents: number;
    reason: string;
    user: string;
    occurred_at: string;
};

export type PosSession = {
    register: string;
    store: string;
};

export type PosProduct = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    price_cents: number;
    /** Wholesale prices by minimum quantity (thousandths), lowest first. */
    price_tiers: { min_quantity: number; price_cents: number }[];
    /** Variants to choose from; a product with variants is not sold itself. */
    variants?: PosProduct[];
    tax_rate: number;
    stock: number;
    image_url: string | null;
};

export type PosCategory = {
    id: string;
    name: string;
};

export type PosCustomer = {
    id: string;
    name: string;
    /** Null when the customer has no credit. */
    credit_available_cents: number | null;
};

export type LastSale = {
    id: string;
    receipt_number: string;
    total_cents: number;
    change_cents: number;
};

export type DiscountType = 'percent' | 'amount';

export type ParkedSale = {
    id: string;
    // Fixed while the sale is parked, resumed and parked again; missing in sales parked before it existed.
    number?: number;
    parked_at: string;
    customer: PosCustomer | null;
    cart: CartItem[];
    // Missing in sales parked before the sale-level discount existed.
    discount?: SaleDiscount;
};

export type CartItem = {
    product: PosProduct;
    quantity: string;
    discountType: DiscountType;
    discountValue: string;
};

export type PaymentMethod = 'cash' | 'card' | 'transfer' | 'credit';

export type PaymentRow = {
    method: PaymentMethod;
    amount: string;
    tendered: string;
    reference: string;
};

export type SaleStatus = 'completed' | 'cancelled';

export type SaleRow = {
    id: string;
    receipt_number: string;
    sold_at: string;
    store: string;
    register: string;
    cashier: string;
    total_cents: number;
    status: SaleStatus;
};

export type SaleFilters = {
    date: string;
    store_id: string;
    register_id: string;
    status: string;
    search: string;
};

export type SaleFilterOption = {
    id: string;
    label: string;
};

export type SaleRegisterOption = SaleFilterOption & {
    store_id: string;
};

export type SaleDetail = {
    id: string;
    receipt_number: string;
    sold_at: string;
    store: string;
    register: string;
    cashier: string;
    customer: string | null;
    status: SaleStatus;
    cancelled_by: string | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    discount_authorized_by: string | null;
    subtotal_cents: number;
    discount_cents: number;
    tax_cents: number;
    total_cents: number;
    items: {
        id: string;
        name: string;
        unit: string | null;
        quantity: number;
        returned_quantity: number;
        returnable_quantity: number;
        returnable_cents: number;
        unit_price_cents: number;
        discount_cents: number;
        line_total_cents: number;
    }[];
    payments: {
        id: string;
        method: PaymentMethod;
        amount_cents: number;
        tendered_cents: number | null;
        change_cents: number;
        reference: string | null;
    }[];
};

export type SaleReturn = {
    id: string;
    returned_at: string;
    user: string;
    reason: string;
    total_cents: number;
    /** Part of the refund credited to the customer's balance instead of paid in cash. */
    credit_cents: number;
    items: {
        name: string;
        quantity: number;
        total_cents: number;
    }[];
    receipt_url: string;
    can_print: boolean;
};
