export type DashboardStats = {
    today: {
        total_cents: number;
        tickets: number;
        average_cents: number;
        cancelled_count: number;
        cancelled_cents: number;
    };
    open_registers: number;
    low_stock: number | null;
    chart: { date: string; total_cents: number; tickets: number }[];
    top_products: {
        name: string;
        unit: string | null;
        quantity: number;
        amount_cents: number;
    }[];
};

export type DashboardShortcut =
    | 'pos'
    | 'register'
    | 'sales'
    | 'inventory'
    | 'purchases';
