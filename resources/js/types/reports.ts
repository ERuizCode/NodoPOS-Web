export type ReportKey =
    | 'sales_by_day'
    | 'by_store_cashier'
    | 'by_product'
    | 'closings';

export type ReportFilters = {
    report: ReportKey;
    from: string;
    to: string;
    store_id: string;
};

export type ReportStore = {
    id: string;
    code: string;
    name: string;
};

export type SalesByDayRow = {
    date: string;
    tickets: number;
    subtotal_cents: number;
    discount_cents: number;
    tax_cents: number;
    total_cents: number;
    cancelled_count: number;
    cancelled_cents: number;
    returns_count: number;
    returns_cents: number;
    net_cents: number;
};

export type StoreCashierRow = {
    store_code: string;
    store_name: string;
    cashier: string;
    tickets: number;
    total_cents: number;
    average_cents: number;
    cash_cents: number;
    card_cents: number;
    transfer_cents: number;
    credit_cents: number;
    returns_cents: number;
};

export type ProductRow = {
    product_id: string;
    name: string;
    unit: string | null;
    quantity: number;
    amount_cents: number;
    share_bp: number;
};

export type ClosingRow = {
    id: string;
    closed_at: string;
    store_code: string;
    register_code: string;
    cashier: string;
    opening_float_cents: number;
    expected_cash_cents: number;
    counted_cash_cents: number;
    difference_cents: number;
    sales_total_cents: number;
    cash_total_cents: number;
    card_total_cents: number;
    transfer_total_cents: number;
    cash_in_cents: number;
    cash_out_cents: number;
    refunds_cents: number;
    credit_payments_cents: number;
    notes: string | null;
};

export type ReportData<Row, Totals = Record<string, number>> = {
    rows: Row[];
    totals: Totals;
};
