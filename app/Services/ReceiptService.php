<?php

namespace App\Services;

use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Barryvdh\DomPDF\PDF;
use Illuminate\Support\Facades\App;

class ReceiptService
{
    /** Renders the 80 mm receipt in the store's locale. */
    public function render(Sale $sale): PDF
    {
        $sale->load(['items.product', 'payments', 'store', 'register', 'user', 'customer', 'cancelledBy']);

        // 80 mm paper (226.77 pt); the height follows the content so there is no blank tail.
        $settings = Setting::values();
        $height = 420 + 28 * $sale->items->count() + 16 * $sale->payments->count() + ($sale->status === 'cancelled' ? 60 : 0) + $this->extraHeight($settings);
        $previous = App::getLocale();
        App::setLocale($sale->store->locale);

        try {
            return PdfFacade::loadView('receipts.sale', ['sale' => $sale, 'settings' => $settings])
                ->setPaper([0, 0, 226.77, $height]);
        } finally {
            App::setLocale($previous);
        }
    }

    /** Renders the 80 mm return receipt in the store's locale. */
    public function returnReceipt(SaleReturn $saleReturn): PDF
    {
        $saleReturn->load(['items.saleItem', 'sale.store', 'store', 'register', 'user']);

        $settings = Setting::values();
        $height = 360 + 28 * $saleReturn->items->count() + $this->extraHeight($settings);
        $previous = App::getLocale();
        App::setLocale($saleReturn->store->locale);

        try {
            return PdfFacade::loadView('receipts.return', ['saleReturn' => $saleReturn, 'settings' => $settings])
                ->setPaper([0, 0, 226.77, $height]);
        } finally {
            App::setLocale($previous);
        }
    }

    /**
     * Room for the business name, header and footer so DomPDF does not cut the receipt.
     *
     * @param  array<string, string|null>  $settings
     */
    private function extraHeight(array $settings): int
    {
        $lines = 0;
        foreach (['business_name', 'receipt_header', 'receipt_footer'] as $key) {
            $lines += $settings[$key] === null ? 0 : substr_count($settings[$key], "\n") + 2;
        }

        return 14 * $lines;
    }
}
