import { usePage } from '@inertiajs/vue3';
import { formatDateTime } from '@/lib/date';

// Formats a UTC timestamp in the user's locale and the app's display timezone.
export function useFormatDate() {
    const page = usePage();

    return (value: string, options?: Intl.DateTimeFormatOptions) =>
        formatDateTime(value, page.props.locale, page.props.timezone, options);
}
