<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    /**
     * Records a stock entry. Money is in cents, quantities in thousandths. Costs include tax, like prices.
     *
     * @param  array<int, array{product_id: string, quantity: int, unit_cost_cents: int}>  $items
     */
    public function record(User $user, Store $store, ?string $supplierId, ?string $invoice, CarbonInterface $purchasedAt, ?string $notes, array $items): Purchase
    {
        return DB::transaction(function () use ($user, $store, $supplierId, $invoice, $purchasedAt, $notes, $items) {
            $store = Store::query()->whereKey($store->id)->where('active', true)->first();

            if ($store === null || ! $user->canAccessStore($store)) {
                throw ValidationException::withMessages(['store_id' => __('common.store_not_allowed')]);
            }

            if ($supplierId !== null && ! Supplier::query()->whereKey($supplierId)->exists()) {
                throw ValidationException::withMessages(['supplier_id' => __('purchases.supplier_unavailable')]);
            }

            if ($items === []) {
                throw ValidationException::withMessages(['items' => __('purchases.empty_items')]);
            }

            $products = Product::query()
                ->whereIn('id', array_column($items, 'product_id'))
                ->where('active', true)
                ->get()
                ->keyBy('id');

            $lines = [];

            foreach ($items as $index => $item) {
                $product = $products->get($item['product_id']);

                if ($product === null) {
                    throw ValidationException::withMessages(["items.$index.product_id" => __('pos.product_unavailable')]);
                }

                if ($item['quantity'] <= 0 || $item['unit_cost_cents'] < 0) {
                    throw ValidationException::withMessages(["items.$index.quantity" => __('pos.invalid_amount')]);
                }

                $total = (int) round($item['quantity'] * $item['unit_cost_cents'] / 1000);

                $lines[] = [
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_cost_cents' => $item['unit_cost_cents'],
                    'total' => $total,
                    'tax' => (int) round($total * $product->tax_rate / (10000 + $product->tax_rate)),
                ];
            }

            $total = array_sum(array_column($lines, 'total'));

            $purchase = Purchase::create([
                'store_id' => $store->id,
                'register_id' => null,
                'supplier_id' => $supplierId,
                'user_id' => $user->id,
                'supplier_invoice' => $invoice,
                'purchased_at' => $purchasedAt,
                'subtotal_cents' => $total,
                'tax_cents' => array_sum(array_column($lines, 'tax')),
                'total_cents' => $total,
                'status' => 'recorded',
                'notes' => $notes,
            ]);

            foreach ($lines as $line) {
                $purchase->items()->create([
                    'product_id' => $line['product_id'],
                    'quantity' => $line['quantity'],
                    'unit_cost_cents' => $line['unit_cost_cents'],
                    'line_total_cents' => $line['total'],
                ]);

                $purchase->movements()->create([
                    'store_id' => $store->id,
                    'register_id' => null,
                    'product_id' => $line['product_id'],
                    'user_id' => $user->id,
                    'type' => 'receipt',
                    'quantity' => $line['quantity'],
                    'notes' => $invoice,
                    'occurred_at' => $purchasedAt,
                ]);
            }

            return $purchase->load('items');
        });
    }

    /** Cancels a recorded purchase and takes its items out of stock again. */
    public function cancel(User $user, Purchase $purchase, string $reason): Purchase
    {
        return DB::transaction(function () use ($user, $purchase, $reason) {
            $purchase = Purchase::query()->whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            if ($purchase->status !== 'recorded') {
                throw ValidationException::withMessages(['reason' => __('purchases.already_cancelled')]);
            }

            if (! $user->canAccessStore($purchase->store_id)) {
                throw ValidationException::withMessages(['reason' => __('common.store_not_allowed')]);
            }

            $purchase->update(['status' => 'cancelled']);

            foreach ($purchase->items as $item) {
                $purchase->movements()->create([
                    'store_id' => $purchase->store_id,
                    'register_id' => null,
                    'product_id' => $item->product_id,
                    'user_id' => $user->id,
                    'type' => 'adjustment',
                    'quantity' => -$item->quantity,
                    'notes' => $reason,
                    'occurred_at' => now(),
                ]);
            }

            return $purchase->refresh();
        });
    }
}
