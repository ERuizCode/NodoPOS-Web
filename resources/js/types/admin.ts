export type Store = {
    id: string;
    code: string;
    name: string;
    phone: string | null;
    tax_id: string | null;
    address: string | null;
    locale: string;
    active: boolean;
    registers_count?: number;
};

export type Register = {
    id: string;
    store_id?: string;
    store?: string;
    code: string;
    name: string;
    active: boolean;
};
