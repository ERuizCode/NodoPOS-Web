export type InventoryRow = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    stock: number;
    min_stock: number;
    low: boolean;
    image_url: string | null;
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
        type: 'sale' | 'purchase' | 'count' | 'transfer';
        id: string;
        label: string;
        linkable: boolean;
    } | null;
};

export type InventoryCountStatus = 'open' | 'applied' | 'cancelled';

export type InventoryCountRow = {
    id: string;
    store: string;
    category: string | null;
    status: InventoryCountStatus;
    user: string;
    items_count: number;
    created_at: string | null;
    applied_at: string | null;
};

export type InventoryCountDetail = {
    id: string;
    store: string;
    category: string | null;
    status: InventoryCountStatus;
    notes: string | null;
    user: string;
    applied_by: string | null;
    created_at: string | null;
    applied_at: string | null;
    items_count: number;
};

/** stock: current stock while open, expected stock once applied (thousandths). */
export type InventoryCountProduct = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    stock: number | null;
    counted: number | null;
    difference: number | null;
    image_url: string | null;
};

export type MovementProduct = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    stock: number;
    min_stock: number;
    image_url: string | null;
};

export type TransferStatus = 'sent' | 'received' | 'cancelled';

export type TransferRow = {
    id: string;
    from: string;
    to: string;
    status: TransferStatus;
    user: string;
    items_count: number;
    sent_at: string;
    received_at: string | null;
};

export type TransferProduct = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    unit: string;
    stock: number;
    image_url: string | null;
};

export type TransferLine = {
    product: TransferProduct;
    quantity: string;
};

/** Quantities in thousandths; received is null until the destination confirms. */
export type TransferItem = {
    id: string;
    name: string;
    code: string | null;
    unit: string;
    sent: number;
    received: number | null;
};

export type TransferDetail = {
    id: string;
    from: string;
    to: string;
    status: TransferStatus;
    notes: string | null;
    user: string;
    received_by: string | null;
    sent_at: string;
    received_at: string | null;
    items: TransferItem[];
};
