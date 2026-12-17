import type { CartItem, DiscountType } from '@/types';

export type LineTotals = {
    gross: number;
    discount: number;
    tax: number;
    total: number;
};

export type SaleDiscount = {
    type: DiscountType;
    value: string;
};

const taxOf = (total: number, rate: number) =>
    Math.round((total * rate) / (10000 + rate));

// Same as Product::unitPriceFor: the wholesale price once the quantity reaches its minimum.
export function unitPrice(item: CartItem, quantity: number): number {
    const { product } = item;

    return product.wholesale_price_cents !== null &&
        product.wholesale_min_quantity !== null &&
        quantity >= product.wholesale_min_quantity
        ? product.wholesale_price_cents
        : product.price_cents;
}

// Same formulas as App\Services\SaleService, for display only (the server recomputes).
export function lineTotals(item: CartItem): LineTotals {
    const quantity = Math.round(Number(item.quantity) * 1000) || 0;
    const value = Math.round(Number(item.discountValue) * 100) || 0;
    const gross = Math.round((unitPrice(item, quantity) * quantity) / 1000);
    const discount =
        item.discountType === 'percent'
            ? Math.round((gross * value) / 10000)
            : value;
    const total = gross - discount;

    return { gross, discount, tax: taxOf(total, item.product.tax_rate), total };
}

// Mirrors SaleService::spreadDiscount: proportional shares with cumulative rounding.
export function spreadDiscount(
    totals: number[],
    discount: SaleDiscount | null,
) {
    const sum = totals.reduce((acc, total) => acc + total, 0);
    const value = Math.round(Number(discount?.value) * 100) || 0;
    const amount =
        discount?.type === 'percent'
            ? Math.round((sum * value) / 10000)
            : discount
              ? value
              : 0;
    let running = 0;
    let given = 0;

    return totals.map((total) => {
        running += total;
        const upTo = sum === 0 ? 0 : Math.round((amount * running) / sum);
        const share = upTo - given;
        given = upTo;

        return share;
    });
}

export function saleTotals(
    items: CartItem[],
    discount: SaleDiscount | null = null,
): LineTotals {
    const lines = items.map(lineTotals);
    const shares = spreadDiscount(
        lines.map((line) => line.total),
        discount,
    );

    return lines.reduce(
        (sum, line, index) => {
            const total = line.total - shares[index];

            return {
                gross: sum.gross + line.gross,
                discount: sum.discount + line.discount + shares[index],
                tax: sum.tax + taxOf(total, items[index].product.tax_rate),
                total: sum.total + total,
            };
        },
        { gross: 0, discount: 0, tax: 0, total: 0 },
    );
}

export const toCents = (value: string): number =>
    Math.round(Number(value) * 100) || 0;
