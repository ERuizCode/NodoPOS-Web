export type Category = {
    id: string;
    name: string;
    description: string | null;
    products_count?: number;
};

export type ProductListItem = {
    id: string;
    name: string;
    barcode: string | null;
    sku: string | null;
    category: string | null;
    price_cents: number;
    unit: string;
    active: boolean;
};

export type ProductForm = {
    id: string;
    category_id: string | null;
    barcode: string | null;
    sku: string | null;
    name: string;
    description: string | null;
    unit: string;
    price: string;
    tax_rate: string;
    active: boolean;
};

export type ProductStorePrice = {
    id: string;
    code: string;
    name: string;
    price: string | null;
    min_stock: string;
};
