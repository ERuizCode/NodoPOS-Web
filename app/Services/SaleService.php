<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(private CustomerCreditService $credit) {}

    /**
     * Rejects a sale that takes more than the store has; kits count their components, summed over the whole cart.
     *
     * @param  array<int, array{product: Product, quantity: int}>  $lines
     */
    private function ensureStock(Store $store, array $lines): void
    {
        $needed = [];
        $lineOf = [];

        foreach ($lines as $index => $line) {
            foreach ($line['product']->stockLines($line['quantity']) as $productId => $quantity) {
                $needed[$productId] = ($needed[$productId] ?? 0) + $quantity;
                $lineOf[$productId] ??= $index;
            }
        }

        // shortcut: not locked, so two registers selling the last units at the same instant can both pass; lock the product rows if that ever matters.
        $stock = InventoryMovement::query()
            ->where('store_id', $store->id)
            ->whereIn('product_id', array_keys($needed))
            ->groupBy('product_id')
            ->selectRaw('product_id, sum(quantity) as total')
            ->pluck('total', 'product_id');

        foreach ($needed as $productId => $quantity) {
            if ($quantity > (int) ($stock[$productId] ?? 0)) {
                $index = $lineOf[$productId];

                throw ValidationException::withMessages(["items.$index.quantity" => __('pos.out_of_stock', ['name' => $lines[$index]['product']->name])]);
            }
        }
    }

    /**
     * Registers a completed sale. Money is in cents, quantities in thousandths, rates in basis points.
     * Prices include tax. Stock is not checked: selling without stock is allowed.
     *
     * @param  array<int, array{product_id: string, quantity: int, discount_type: string|null, discount_value: int}>  $items
     * @param  array<int, array{method: string, amount: int, tendered: int|null, reference: string|null}>  $payments
     * @param  array{type: string, value: int}|null  $saleDiscount  percent in basis points or amount in cents, spread over the lines
     */
    public function sell(User $user, RegisterOpening $opening, array $items, array $payments, ?string $customerId, ?array $saleDiscount = null, ?string $discountAuthorizedBy = null): Sale
    {
        return DB::transaction(function () use ($user, $opening, $items, $payments, $customerId, $saleDiscount, $discountAuthorizedBy) {
            $opening = RegisterOpening::query()->whereKey($opening->id)->lockForUpdate()->firstOrFail();

            if ($opening->status !== 'open' || $opening->user_id !== $user->id) {
                throw ValidationException::withMessages(['items' => __('register_sessions.not_open')]);
            }

            // Serializes the receipt sequence of this register.
            $register = Register::query()->withTrashed()->whereKey($opening->register_id)->lockForUpdate()->firstOrFail();
            $store = $opening->store()->withTrashed()->firstOrFail();

            if ($store->trashed() || ! $store->active || $register->trashed() || ! $register->active || ! $user->canAccessStore($store)) {
                throw ValidationException::withMessages(['items' => __('register_sessions.store_not_allowed')]);
            }

            $products = Product::query()
                ->with(['priceTiers', 'kitItems', 'storePrices' => fn ($query) => $query->where('store_id', $store->id)])
                ->whereIn('id', array_column($items, 'product_id'))
                ->where('active', true)
                ->get()
                ->keyBy('id');

            // A product with variants only groups them; the cashier sells one of its variants.
            $parents = Product::query()->whereIn('parent_id', $products->keys())->distinct()->pluck('parent_id')->all();
            $lines = [];

            foreach ($items as $index => $item) {
                $product = $products->get($item['product_id']);

                if ($product === null) {
                    throw ValidationException::withMessages(["items.$index.product_id" => __('pos.product_unavailable')]);
                }

                if (in_array($product->id, $parents, true)) {
                    throw ValidationException::withMessages(["items.$index.product_id" => __('pos.choose_variant')]);
                }

                if ($item['quantity'] <= 0 || $item['discount_value'] < 0) {
                    throw ValidationException::withMessages(["items.$index.quantity" => __('pos.invalid_amount')]);
                }

                $unitPrice = $product->unitPriceFor($store, $item['quantity']);
                $gross = self::lineGross($unitPrice, $item['quantity']);

                $discount = match ($item['discount_type']) {
                    'percent' => (int) round($gross * $item['discount_value'] / 10000),
                    'amount' => $item['discount_value'],
                    default => 0,
                };

                if ($discount > $gross) {
                    throw ValidationException::withMessages(["items.$index.discount_value" => __('pos.discount_too_large')]);
                }

                $lines[] = [
                    'product' => $product,
                    'quantity' => $item['quantity'],
                    'unit_price' => $unitPrice,
                    'list_price' => $product->priceAt($store),
                    'gross' => $gross,
                    'discount' => $discount,
                    'tax_rate' => $product->tax_rate,
                    'ieps_rate' => $product->ieps_rate,
                ];
            }

            if (Setting::values()['out_of_stock'] === 'block') {
                $this->ensureStock($store, $lines);
            }

            $shares = self::spreadDiscount(array_map(fn (array $line) => $line['gross'] - $line['discount'], $lines), $saleDiscount);

            foreach ($lines as $index => &$line) {
                $line['discount'] += $shares[$index];
                $line['total'] = $line['gross'] - $line['discount'];
                $line['tax'] = self::lineTax($line['total'], $line['tax_rate']);
            }
            unset($line);

            $total = array_sum(array_column($lines, 'total'));

            if (array_sum(array_column($payments, 'amount')) !== $total) {
                throw ValidationException::withMessages(['payments' => __('pos.payments_mismatch')]);
            }

            if (count(array_filter($payments, fn (array $payment) => $payment['method'] === 'cash')) > 1) {
                throw ValidationException::withMessages(['payments' => __('pos.one_cash_payment')]);
            }

            foreach ($payments as $payment) {
                if ($payment['amount'] <= 0) {
                    throw ValidationException::withMessages(['payments' => __('pos.invalid_amount')]);
                }
            }

            $credit = array_sum(array_column(array_filter($payments, fn (array $payment) => $payment['method'] === 'credit'), 'amount'));

            if ($credit > 0) {
                if ($customerId === null) {
                    throw ValidationException::withMessages(['payments' => __('credit.needs_customer')]);
                }

                $this->credit->assertAvailable($customerId, $credit, 'payments');
            }

            $paymentRows = [];

            foreach ($payments as $payment) {
                $isCash = $payment['method'] === 'cash';
                $tendered = $isCash ? ($payment['tendered'] ?? $payment['amount']) : null;

                if ($tendered !== null && $tendered < $payment['amount']) {
                    throw ValidationException::withMessages(['payments' => __('pos.tendered_too_low')]);
                }

                $paymentRows[] = [
                    'method' => $payment['method'],
                    'amount_cents' => $payment['amount'],
                    'tendered_cents' => $tendered,
                    'change_cents' => $tendered === null ? 0 : $tendered - $payment['amount'],
                    'reference' => $payment['reference'],
                ];
            }

            $sequence = (int) Sale::query()->where('register_id', $register->id)->max('sequence') + 1;

            $sale = Sale::create([
                'store_id' => $store->id,
                'register_id' => $register->id,
                'user_id' => $user->id,
                'customer_id' => $customerId,
                'register_opening_id' => $opening->id,
                // Only kept when the sale really has a discount.
                'discount_authorized_by' => array_sum(array_column($lines, 'discount')) > 0 ? $discountAuthorizedBy : null,
                'receipt_number' => Sale::receiptNumber($store, $register, $sequence),
                'sequence' => $sequence,
                'sold_at' => now(),
                'subtotal_cents' => array_sum(array_column($lines, 'gross')),
                'discount_cents' => array_sum(array_column($lines, 'discount')),
                'tax_cents' => array_sum(array_column($lines, 'tax')),
                'total_cents' => $total,
                'status' => 'completed',
            ]);

            foreach ($lines as $line) {
                $sale->items()->create([
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'quantity' => $line['quantity'],
                    'unit_price_cents' => $line['unit_price'],
                    'list_price_cents' => $line['list_price'],
                    'discount_cents' => $line['discount'],
                    'tax_rate' => $line['tax_rate'],
                    'ieps_rate' => $line['ieps_rate'],
                    'tax_cents' => $line['tax'],
                    'line_total_cents' => $line['total'],
                    // Snapshot of the recipe, so cancels and returns put back what was taken.
                    'kit_components' => $line['product']->kitItems->isEmpty()
                        ? null
                        : $line['product']->kitItems->pluck('quantity', 'component_id')->all(),
                ]);

                foreach ($line['product']->stockLines($line['quantity']) as $productId => $quantity) {
                    $sale->movements()->create([
                        'store_id' => $store->id,
                        'register_id' => $register->id,
                        'product_id' => $productId,
                        'user_id' => $user->id,
                        'type' => 'sale',
                        'quantity' => -$quantity,
                        'occurred_at' => now(),
                    ]);
                }
            }

            foreach ($paymentRows as $row) {
                $sale->payments()->create($row);
            }

            if ($credit > 0) {
                $this->credit->book($customerId, 'sale', $credit, $user, $store->id, $sale, $opening->id);
            }

            return $sale->load(['items', 'payments']);
        });
    }

    /** Quantity in thousandths. Shared with the sync push so both apply the same rounding. */
    public static function lineGross(int $unitPriceCents, int $quantity): int
    {
        return (int) round($unitPriceCents * $quantity / 1000);
    }

    /**
     * Splits a sale-level discount over the line totals in proportion, with cumulative rounding
     * so the shares add up exactly and no line goes below zero. resources/js/lib/sale.ts mirrors it.
     *
     * @param  array<int, int>  $totals  line totals in cents
     * @param  array{type: string, value: int}|null  $discount
     * @return array<int, int>
     */
    public static function spreadDiscount(array $totals, ?array $discount): array
    {
        $sum = array_sum($totals);
        $amount = match ($discount['type'] ?? null) {
            'percent' => (int) round($sum * $discount['value'] / 10000),
            'amount' => $discount['value'],
            default => 0,
        };

        if ($amount > $sum) {
            throw ValidationException::withMessages(['discount_value' => __('pos.discount_too_large')]);
        }

        $shares = [];
        $running = 0;
        $given = 0;

        foreach ($totals as $index => $lineTotal) {
            $running += $lineTotal;
            $upTo = $sum === 0 ? 0 : (int) round($amount * $running / $sum);
            $shares[$index] = $upTo - $given;
            $given = $upTo;
        }

        return $shares;
    }

    /** Tax already included in a line total, rate in basis points. */
    public static function lineTax(int $lineTotalCents, int $taxRate): int
    {
        return (int) round($lineTotalCents * $taxRate / (10000 + $taxRate));
    }

    /** Cancels a completed sale and returns its items to stock. */
    public function cancel(User $user, Sale $sale, string $reason): Sale
    {
        return DB::transaction(function () use ($user, $sale, $reason) {
            $sale = Sale::query()->whereKey($sale->id)->lockForUpdate()->firstOrFail();

            if ($sale->status !== 'completed') {
                throw ValidationException::withMessages(['reason' => __('sales.already_cancelled')]);
            }

            if (! $user->canAccessStore($sale->store_id)) {
                throw ValidationException::withMessages(['reason' => __('common.store_not_allowed')]);
            }

            if ($sale->returns()->exists()) {
                throw ValidationException::withMessages(['reason' => __('sales.has_returns')]);
            }

            if (! $sale->sessionStillOpen()) {
                throw ValidationException::withMessages(['reason' => __('sales.session_closed')]);
            }

            $sale->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
                'cancellation_reason' => $reason,
            ]);

            $credit = (int) $sale->payments()->where('method', 'credit')->sum('amount_cents');

            if ($credit > 0 && $sale->customer_id !== null) {
                $this->credit->book($sale->customer_id, 'cancellation', -$credit, $user, $sale->store_id, $sale);
            }

            $products = Product::withTrashed()->with('kitItems')->whereIn('id', $sale->items->pluck('product_id'))->get()->keyBy('id');

            foreach ($sale->items as $item) {
                foreach ($item->stockLines($item->quantity, $products->get($item->product_id)) as $productId => $quantity) {
                    $sale->movements()->create([
                        'store_id' => $sale->store_id,
                        'register_id' => $sale->register_id,
                        'product_id' => $productId,
                        'user_id' => $user->id,
                        'type' => 'return',
                        'quantity' => $quantity,
                        'notes' => $reason,
                        'occurred_at' => now(),
                    ]);
                }
            }

            return $sale->refresh();
        });
    }
}
