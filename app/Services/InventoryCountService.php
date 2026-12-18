<?php

namespace App\Services;

use App\Models\Category;
use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryCountService
{
    public function start(User $user, Store $store, ?Category $category, ?string $notes): InventoryCount
    {
        return DB::transaction(function () use ($user, $store, $category, $notes) {
            // Locking the store serializes two users starting a count for it at the same time.
            $store = Store::query()->whereKey($store->id)->where('active', true)->lockForUpdate()->first();

            if ($store === null || ! $user->canAccessStore($store)) {
                throw ValidationException::withMessages(['store_id' => __('common.store_not_allowed')]);
            }

            if (InventoryCount::query()->where('store_id', $store->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['store_id' => __('inventory_counts.already_open')]);
            }

            return InventoryCount::create([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'category_id' => $category?->id,
                'status' => 'open',
                'notes' => $notes,
            ]);
        });
    }

    /**
     * Saves counted quantities; a null quantity removes the product from the count.
     *
     * @param  array<string, int|null>  $lines  product id => counted thousandths
     */
    public function saveLines(InventoryCount $count, array $lines): void
    {
        DB::transaction(function () use ($count, $lines) {
            $count = $this->lockOpen($count, 'lines');

            $valid = Product::query()
                ->stockable()
                ->whereIn('id', array_keys($lines))
                ->where('active', true)
                ->when($count->category_id !== null, fn ($query) => $query->where('category_id', $count->category_id))
                ->pluck('id')
                ->all();

            foreach ($lines as $productId => $quantity) {
                if (! in_array($productId, $valid, true)) {
                    throw ValidationException::withMessages(['lines' => __('inventory_counts.invalid_product')]);
                }

                if ($quantity === null) {
                    $count->items()->where('product_id', $productId)->delete();

                    continue;
                }

                $count->items()->updateOrCreate(['product_id' => $productId], ['counted_quantity' => $quantity]);
            }
        });
    }

    /** Adjusts each counted product to its counted quantity, using the stock at this moment. */
    public function apply(User $user, InventoryCount $count): InventoryCount
    {
        return DB::transaction(function () use ($user, $count) {
            $count = $this->lockOpen($count, 'count');
            $items = $count->items()->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['count' => __('inventory_counts.empty')]);
            }

            $stock = InventoryMovement::query()
                ->where('store_id', $count->store_id)
                ->whereIn('product_id', $items->pluck('product_id'))
                ->groupBy('product_id')
                ->selectRaw('product_id, sum(quantity) as stock')
                ->pluck('stock', 'product_id');

            foreach ($items as $item) {
                $expected = (int) ($stock[$item->product_id] ?? 0);
                $difference = $item->counted_quantity - $expected;

                $item->update(['expected_quantity' => $expected, 'difference' => $difference]);

                if ($difference !== 0) {
                    $count->movements()->create([
                        'store_id' => $count->store_id,
                        'register_id' => null,
                        'product_id' => $item->product_id,
                        'user_id' => $user->id,
                        'type' => 'adjustment',
                        'quantity' => $difference,
                        // Stored notes are data, not interface text, so the fallback stays untranslated.
                        'notes' => $count->notes ?? 'Physical count',
                        'occurred_at' => now(),
                    ]);
                }
            }

            $count->update(['status' => 'applied', 'applied_by' => $user->id, 'applied_at' => now()]);

            return $count;
        });
    }

    public function cancel(InventoryCount $count): InventoryCount
    {
        return DB::transaction(function () use ($count) {
            $count = $this->lockOpen($count, 'count');
            $count->update(['status' => 'cancelled']);

            return $count;
        });
    }

    private function lockOpen(InventoryCount $count, string $errorKey): InventoryCount
    {
        $count = InventoryCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();

        if ($count->status !== 'open') {
            throw ValidationException::withMessages([$errorKey => __('inventory_counts.not_open')]);
        }

        return $count;
    }
}
