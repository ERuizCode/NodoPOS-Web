export type DashboardPeriod = 'today' | '7d' | '30d' | 'month';

export type DashboardAlert =
    | { type: 'low_stock'; count: number; store_id: string | null }
    | {
          type: 'register_open_long';
          opening_id: string;
          register: string;
          user: string;
          hours: number;
          can_close: boolean;
      }
    | { type: 'transfers_to_receive'; count: number }
    | {
          type: 'customer_credit';
          count: number;
          amount_cents: number;
          can_view: boolean;
      };

export type DashboardStats = {
    kpis: {
        total_cents: number;
        tickets: number;
        average_cents: number;
        profit_cents: number;
        missing_cost_products: number;
        cancelled_count: number;
        cancelled_cents: number;
    };
    previous: {
        total_cents: number;
        tickets: number;
        average_cents: number;
        profit_cents: number;
    };
    chart:
        | {
              mode: 'hour';
              points: { hour: number; total_cents: number; tickets: number }[];
          }
        | {
              mode: 'day';
              points: { date: string; total_cents: number; tickets: number }[];
          };
    payment_methods: { method: string; amount_cents: number }[];
    categories: { name: string | null; amount_cents: number }[];
    top_products: {
        name: string;
        unit: string | null;
        quantity: number;
        amount_cents: number;
    }[];
    alerts: DashboardAlert[];
};

export type DashboardShortcut =
    | 'pos'
    | 'register'
    | 'sales'
    | 'inventory'
    | 'purchases';
