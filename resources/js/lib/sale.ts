import { toCents } from '@/lib/money';
import { toThousandths } from '@/lib/quantity';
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

// Same as Product::unitPriceFor: the highest wholesale tier the quantity reaches.
export function unitPrice(item: CartItem, quantity: number): number {
    const tier = item.product.price_tiers.findLast(
        (tier) => quantity >= tier.min_quantity,
    );

    return tier?.price_cents ?? item.product.price_cents;
}
// Same formulas as App\Services\SaleService, for display only (the server recomputes).
export function lineTotals(item: CartItem): LineTotals {
    const quantity = toThousandths(item.quantity) || 0;
    const value = toCents(item.discountValue);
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
    const value = toCents(discount?.value ?? '');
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
