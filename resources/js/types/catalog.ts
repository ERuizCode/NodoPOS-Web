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
    image_url: string | null;
};

export type ProductForm = {
    id: string;
    category_id: string | null;
    barcode: string | null;
    sku: string | null;
    name: string;
    description: string | null;
    image_url: string | null;
    unit: string;
    price: string;
    wholesale_price: string | null;
    wholesale_min_quantity: string | null;
    tax_rate: string;
    active: boolean;
};

export type Customer = {
    id: string;
    name: string;
    tax_id: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    notes: string | null;
};

export type Supplier = {
    id: string;
    name: string;
    tax_id: string | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
};

export type ProductStorePrice = {
    id: string;
    code: string;
    name: string;
    price: string | null;
    min_stock: string;
};
