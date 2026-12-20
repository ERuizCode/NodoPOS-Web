import { toCents } from '@/lib/money';
import { toThousandths } from '@/lib/quantity';
import type { CartItem, DiscountType } from '@/types';

export type LineTotals = {
    gross: number;
    discount: number;
    tax: number;
    total: number;
};

/** Tax per rate (basis points) and what the customer saves (wholesale and discounts). */
export type SaleSummary = LineTotals & {
    taxes: { rate: number; base: number; tax: number }[];
    savings: number;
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
): SaleSummary {
    const lines = items.map(lineTotals);
    const shares = spreadDiscount(
        lines.map((line) => line.total),
        discount,
    );
    const taxes = new Map<
        number,
        { rate: number; base: number; tax: number }
    >();
    const sum: SaleSummary = {
        gross: 0,
        discount: 0,
        tax: 0,
        total: 0,
        taxes: [],
        savings: 0,
    };

    lines.forEach((line, index) => {
        const product = items[index].product;
        const total = line.total - shares[index];
        const tax = taxOf(total, product.tax_rate);
        const listGross = Math.round(
            (product.price_cents *
                (toThousandths(items[index].quantity) || 0)) /
                1000,
        );
        const byRate = taxes.get(product.tax_rate) ?? {
            rate: product.tax_rate,
            base: 0,
            tax: 0,
        };

        byRate.base += total - tax;
        byRate.tax += tax;
        taxes.set(product.tax_rate, byRate);
        sum.gross += line.gross;
        sum.discount += line.discount + shares[index];
        sum.tax += tax;
        sum.total += total;
        sum.savings += listGross - line.gross + line.discount + shares[index];
    });

    sum.taxes = [...taxes.values()].sort((a, b) => b.rate - a.rate);

    return sum;
}
