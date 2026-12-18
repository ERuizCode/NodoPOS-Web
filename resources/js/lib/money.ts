import { usePage } from '@inertiajs/vue3';

export function formatCents(cents: number, locale: string): string {
    return new Intl.NumberFormat(locale === 'es' ? 'es-MX' : 'en-US', {
        style: 'currency',
        currency: 'MXN',
    }).format(cents / 100);
}

// Formatter in the current user's locale, for components.
export const useFormatCents = () => {
    const page = usePage();

    return (cents: number) => formatCents(cents, page.props.locale);
};
