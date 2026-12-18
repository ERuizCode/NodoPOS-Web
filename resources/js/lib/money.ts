import { usePage } from '@inertiajs/vue3';

export function formatCents(cents: number, locale: string): string {
    return new Intl.NumberFormat(locale === 'es' ? 'es-MX' : 'en-US', {
        style: 'currency',
        currency: 'MXN',
    }).format(cents / 100);
}

// Typed amounts (decimal strings) to cents; anything unparsable counts as 0.
export const toCents = (value: string): number =>
    Math.round(Number(value) * 100) || 0;

// Cents back to the decimal string an amount input expects.
export const centsToInput = (cents: number): string => (cents / 100).toFixed(2);

// Formatter in the current user's locale, for components.
export const useFormatCents = () => {
    const page = usePage();

    return (cents: number) => formatCents(cents, page.props.locale);
};
