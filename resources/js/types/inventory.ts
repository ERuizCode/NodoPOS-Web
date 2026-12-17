export type InventoryRow = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    stock: number;
    min_stock: number;
    low: boolean;
};

export type InventoryFilters = {
    store_id: string;
    search: string;
    category_id: string;
    low_only: boolean;
};

export type InventoryOption = {
    id: string;
    label: string;
};

export type InventoryCategory = {
    id: string;
    name: string;
};

export type AdjustTarget = {
    id: string;
    name: string;
    unit: string;
    stock: number;
};

export type MovementType =
    | 'receipt'
    | 'sale'
    | 'adjustment'
    | 'return'
    | 'transfer';

export type MovementRow = {
    id: string;
    occurred_at: string;
    type: MovementType;
    quantity: number;
    user: string | null;
    notes: string | null;
    source: {
        type: 'sale' | 'purchase';
        id: string;
        label: string;
        linkable: boolean;
    } | null;
};

export type MovementProduct = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    stock: number;
    min_stock: number;
};
