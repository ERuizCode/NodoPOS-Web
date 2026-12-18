// Times travel as UTC ISO strings; show them in the store's zone, not the browser's.
export function formatDateTime(
    value: string,
    locale: string,
    timeZone: string,
    options: Intl.DateTimeFormatOptions = {},
): string {
    return new Date(value).toLocaleString(locale, { timeZone, ...options });
}
