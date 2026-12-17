import type { CartItem } from '@/types';

export type LineTotals = {
    gross: number;
    discount: number;
    tax: number;
    total: number;
};

// Same formulas as App\Services\SaleService, for display only (the server recomputes).
export function lineTotals(item: CartItem): LineTotals {
    const quantity = Math.round(Number(item.quantity) * 1000) || 0;
    const value = Math.round(Number(item.discountValue) * 100) || 0;
    const gross = Math.round((item.product.price_cents * quantity) / 1000);
    const discount =
        item.discountType === 'percent'
            ? Math.round((gross * value) / 10000)
            : value;
    const total = gross - discount;
    const rate = item.product.tax_rate;
    const tax = Math.round((total * rate) / (10000 + rate));

    return { gross, discount, tax, total };
}

export function saleTotals(items: CartItem[]): LineTotals {
    return items.reduce(
        (sum, item) => {
            const line = lineTotals(item);

            return {
                gross: sum.gross + line.gross,
                discount: sum.discount + line.discount,
                tax: sum.tax + line.tax,
                total: sum.total + line.total,
            };
        },
        { gross: 0, discount: 0, tax: 0, total: 0 },
    );
}

export const toCents = (value: string): number =>
    Math.round(Number(value) * 100) || 0;
