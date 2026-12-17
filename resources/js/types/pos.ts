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
