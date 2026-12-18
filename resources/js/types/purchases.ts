export type PurchaseStatus = 'recorded' | 'cancelled';

export type PurchaseRow = {
    id: string;
    purchased_at: string;
    store: string;
    supplier: string | null;
    invoice: string | null;
    items_count: number;
    total_cents: number;
    status: PurchaseStatus;
};

export type PurchaseFilters = {
    store_id: string;
    supplier_id: string;
    status: string;
    date_from: string;
    date_to: string;
    search: string;
};

export type PurchaseOption = {
    id: string;
    label: string;
};

export type PurchaseSupplier = {
    id: string;
    name: string;
};

export type PurchaseProduct = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    tax_rate: number;
    last_cost_cents: number | null;
    image_url: string | null;
};

export type PurchaseLine = {
    product: PurchaseProduct;
    quantity: string;
    unitCost: string;
};

export type PurchaseDetail = {
    id: string;
    purchased_at: string;
    store: string;
    supplier: string | null;
    invoice: string | null;
    user: string;
    status: PurchaseStatus;
    notes: string | null;
    cancelled_by: string | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    subtotal_cents: number;
    tax_cents: number;
    total_cents: number;
    items: {
        id: string;
        name: string;
        unit: string;
        quantity: number;
        unit_cost_cents: number;
        line_total_cents: number;
    }[];
};
