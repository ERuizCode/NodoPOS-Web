<?php

namespace App\Services;

use App\Models\Product;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleReturnService
{
    public function __construct(private CustomerCreditService $credit) {}

    /**
     * Registers a partial or full return of a completed sale; stock comes back as `return` movements.
     *
     * @param  array<int, array{sale_item_id: string, quantity: int}>  $items  quantity in thousandths
     */
    public function return(User $user, Sale $sale, array $items, string $reason): SaleReturn
    {
        return DB::transaction(function () use ($user, $sale, $items, $reason) {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['reason' => __('sales.already_cancelled')]);
            }

            // The return is booked in the user's current session at the sale's store, not the sale's session.
            $opening = RegisterOpening::query()
                ->where('user_id', $user->id)
                ->where('store_id', $sale->store_id)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($opening === null) {
                throw ValidationException::withMessages(['items' => __('sale_returns.no_open_session')]);
            }

            $saleItems = $sale->items()
                ->withSum('returnItems as returned_quantity', 'quantity')
                ->withSum('returnItems as returned_total_cents', 'total_cents')
                ->withSum('returnItems as returned_tax_cents', 'tax_cents')
                ->get()
                ->keyBy('id');

            // Lines with quantity 0 are skipped; repeated lines for the same item are added up.
            $lines = [];

            foreach ($items as $index => $line) {
                $item = $saleItems->get($line['sale_item_id']);

                if ($item === null) {
                    throw ValidationException::withMessages(["items.$index.sale_item_id" => __('sale_returns.invalid_item')]);
                }

                $quantity = (int) $line['quantity'];

                if ($quantity <= 0) {
                    continue;
                }

                if (isset($lines[$item->id])) {
                    $lines[$item->id]['quantity'] += $quantity;
                } else {
                    $lines[$item->id] = ['index' => $index, 'item' => $item, 'quantity' => $quantity];
                }
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['items' => __('sale_returns.nothing_to_return')]);
            }

            $rows = [];
            $total = 0;
            $tax = 0;

            foreach ($lines as $line) {
                $item = $line['item'];
                $remaining = $item->quantity - (int) $item->returned_quantity;

                if ($line['quantity'] > $remaining) {
                    throw ValidationException::withMessages(["items.{$line['index']}.quantity" => __('sale_returns.too_many')]);
                }

                // Returning the rest of a line refunds its exact remaining total and tax so rounding never leaves cents behind.
                $isRest = $line['quantity'] === $remaining;
                $lineTotal = $isRest
                    ? $item->line_total_cents - (int) $item->returned_total_cents
                    : (int) round($item->line_total_cents * $line['quantity'] / $item->quantity);
                $lineTax = $isRest
                    ? $item->tax_cents - (int) $item->returned_tax_cents
                    : SaleService::lineTax($lineTotal, $item->tax_rate);

                $rows[] = [
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $line['quantity'],
                    'total_cents' => $lineTotal,
                    'tax_cents' => $lineTax,
                ];
                $total += $lineTotal;
                $tax += $lineTax;
            }

            // What was paid on credit is refunded to the customer's balance first; only the rest leaves the drawer.
            $creditLeft = (int) $sale->payments()->where('method', 'credit')->sum('amount_cents')
                - (int) $sale->returns()->sum('credit_cents');
            $creditRefund = $sale->customer_id === null ? 0 : max(0, min($total, $creditLeft));

            $saleReturn = SaleReturn::create([
                'sale_id' => $sale->id,
                'store_id' => $sale->store_id,
                'register_id' => $opening->register_id,
                'register_opening_id' => $opening->id,
                'user_id' => $user->id,
                'returned_at' => now(),
                'reason' => $reason,
                'total_cents' => $total,
                'tax_cents' => $tax,
                'credit_cents' => $creditRefund,
            ]);

            if ($creditRefund > 0) {
                $this->credit->book((string) $sale->customer_id, 'return', -$creditRefund, $user, $sale->store_id, $saleReturn, $opening->id);
            }

            $products = Product::withTrashed()->with('kitItems')->whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

            foreach ($rows as $row) {
                $saleReturn->items()->create([
                    'sale_item_id' => $row['sale_item_id'],
                    'quantity' => $row['quantity'],
                    'total_cents' => $row['total_cents'],
                    'tax_cents' => $row['tax_cents'],
                ]);

                $lines = $products->get($row['product_id'])?->stockLines($row['quantity']) ?? [$row['product_id'] => $row['quantity']];

                foreach ($lines as $productId => $quantity) {
                    $saleReturn->movements()->create([
                        'store_id' => $sale->store_id,
                        'register_id' => $opening->register_id,
                        'product_id' => $productId,
                        'user_id' => $user->id,
                        'type' => 'return',
                        'quantity' => $quantity,
                        'notes' => $reason,
                        'occurred_at' => now(),
                    ]);
                }
            }

            return $saleReturn->load('items');
        });
    }
}
