import { trans } from 'laravel-vue-i18n';
import { toast } from 'vue-sonner';
import SaleController from '@/actions/App/Http/Controllers/SaleController';

const isTouch = window.matchMedia('(pointer: coarse)').matches;

// Prints the receipt PDF from a hidden frame so no tab opens. Phones download a PDF in a frame, so they get a tab.
export function printReceipt(id: string): void {
    const url = SaleController.receipt.url(id);

    if (isTouch) {
        window.open(url, '_blank', 'noopener');

        return;
    }

    // The frame takes focus to print; give it back so keys (Enter on "New sale") keep working.
    const previous = document.activeElement as HTMLElement | null;
    document.getElementById('receipt-frame')?.remove();
    const frame = document.createElement('iframe');
    frame.id = 'receipt-frame';
    frame.title = trans('sales.print_receipt');
    frame.className = 'fixed right-0 bottom-0 size-0 border-0';
    frame.src = url;
    frame.onload = () => {
        try {
            frame.contentWindow?.focus();
            frame.contentWindow?.print();
            previous?.focus();
        } catch {
            window.open(url, '_blank', 'noopener');
        }
    };
    document.body.appendChild(frame);
    toast.info(trans('pos.printing'), { id: 'pos-printing', duration: 2000 });
}
