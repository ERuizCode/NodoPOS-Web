import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import Swal from 'sweetalert2';

// The app's own button looks (see components/ui/button) instead of SweetAlert's.
const button =
    'inline-flex h-9 items-center justify-center rounded-md px-4 text-sm font-medium transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

/** Asks before deleting; resolves true only when the user confirms. */
export async function confirmDelete(
    title: string,
    text: string,
    confirmText = trans('Delete'),
): Promise<boolean> {
    const result = await Swal.fire({
        title,
        text,
        icon: 'warning',
        // Follow the app's light/dark mode, which useAppearance sets as a class on <html>.
        theme: document.documentElement.classList.contains('dark')
            ? 'dark'
            : 'light',
        showCancelButton: true,
        confirmButtonText: confirmText,
        cancelButtonText: trans('common.cancel'),
        // Cancel first and focused: Enter or a stray tap never deletes.
        reverseButtons: true,
        focusCancel: true,
        // Close at once: a hide animation whose animationend never fires leaves the overlay blocking the page.
        hideClass: { popup: '' },
        buttonsStyling: false,
        customClass: {
            actions: 'gap-2',
            confirmButton: `${button} bg-destructive text-white hover:bg-destructive/90`,
            cancelButton: `${button} bg-secondary text-secondary-foreground hover:bg-secondary/80`,
        },
    });

    return result.isConfirmed;
}

/** Asks before deleting and, when confirmed, sends the DELETE request. */
export async function confirmAndDelete(
    title: string,
    text: string,
    url: string,
): Promise<void> {
    if (await confirmDelete(title, text)) {
        router.delete(url);
    }
}
