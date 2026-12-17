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
    opening_float_cents: number;
    expected_cash_cents: number;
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
};

export type LastSale = {
    id: string;
    receipt_number: string;
    total_cents: number;
    change_cents: number;
};

export type DiscountType = 'percent' | 'amount';

export type CartItem = {
    product: PosProduct;
    quantity: string;
    discountType: DiscountType;
    discountValue: string;
};

export type PaymentMethod = 'cash' | 'card' | 'transfer';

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
    subtotal_cents: number;
    discount_cents: number;
    tax_cents: number;
    total_cents: number;
    items: {
        id: string;
        name: string;
        unit: string | null;
        quantity: number;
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
