export type Category = {
    id: string;
    name: string;
    description: string | null;
    products_count?: number;
};

export type ProductListItem = {
    id: string;
    name: string;
    /** Name of the parent when this product is a variant. */
    parent: string | null;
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
    parent_id: string | null;
    barcode: string | null;
    sku: string | null;
    name: string;
    description: string | null;
    image_url: string | null;
    unit: string;
    price: string;
    price_tiers: { min_quantity: string; price: string }[];
    kit_items: { component_id: string; quantity: string }[];
    tax_rate: string;
    sat_product_code: string | null;
    sat_unit_code: string | null;
    ieps_rate: string;
    active: boolean;
};

export type Customer = {
    id: string;
    name: string;
    tax_id: string | null;
    legal_name: string | null;
    tax_regime: string | null;
    tax_postal_code: string | null;
    cfdi_use: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    notes: string | null;
    credit_limit: string;
};

export type CustomerRow = Pick<
    Customer,
    'id' | 'name' | 'tax_id' | 'email' | 'phone'
> & {
    credit_limit_cents: number;
    /** What the customer owes; negative is money in the customer's favor. */
    credit_balance_cents: number;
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
