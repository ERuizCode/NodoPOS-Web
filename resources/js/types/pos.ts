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
