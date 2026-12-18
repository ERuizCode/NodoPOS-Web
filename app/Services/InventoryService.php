<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Active products with `stock` and `min_stock` (thousandths) at a store, in a single query.
     *
     * @return Builder<Product>
     */
    public function stockQuery(Store|string $store): Builder
    {
        $storeId = $store instanceof Store ? $store->id : $store;

        $totals = InventoryMovement::query()
            ->selectRaw('product_id, sum(quantity) as stock')
            ->where('store_id', $storeId)
            ->groupBy('product_id');

        return Product::query()
            ->stockable()
            ->where('products.active', true)
            ->leftJoinSub($totals, 'stock_totals', 'stock_totals.product_id', '=', 'products.id')
            ->leftJoin('product_store', fn ($join) => $join
                ->on('product_store.product_id', '=', 'products.id')
                ->where('product_store.store_id', $storeId)
                ->whereNull('product_store.deleted_at'))
            ->select('products.*')
            ->selectRaw('coalesce(stock_totals.stock, 0) as stock')
            ->selectRaw('coalesce(product_store.min_stock, 0) as min_stock');
    }

    /**
     * Number of (product, store) pairs under their minimum stock.
     *
     * @param  array<int, string>  $storeIds
     */
    public function lowStockCount(array $storeIds): int
    {
        if ($storeIds === []) {
            return 0;
        }

        return DB::table('product_store')
            ->join('products', 'products.id', '=', 'product_store.product_id')
            ->whereNull('product_store.deleted_at')
            ->whereNull('products.deleted_at')
            ->where('products.active', true)
            ->whereIn('product_store.store_id', $storeIds)
            ->where('product_store.min_stock', '>', 0)
            // Same as Product::stockable(): kits and parents hold no stock of their own.
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('product_kit_items')->whereColumn('product_kit_items.kit_id', 'products.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('products as variants')->whereColumn('variants.parent_id', 'products.id')->whereNull('variants.deleted_at'))
            ->whereRaw('coalesce((select sum(m.quantity) from inventory_movements m where m.product_id = product_store.product_id and m.store_id = product_store.store_id), 0) < product_store.min_stock')
            ->count();
    }

    /** Manual stock correction; $quantity is signed thousandths. */
    public function adjust(User $user, Store $store, Product $product, int $quantity, string $notes): InventoryMovement
    {
        return DB::transaction(function () use ($user, $store, $product, $quantity, $notes) {
            if ($quantity === 0) {
                throw ValidationException::withMessages(['quantity' => __('inventory.quantity_not_zero')]);
            }

            $store = Store::query()->whereKey($store->id)->where('active', true)->first();

            if ($store === null || ! $user->canAccessStore($store)) {
                throw ValidationException::withMessages(['store_id' => __('common.store_not_allowed')]);
            }

            $product = Product::query()->stockable()->whereKey($product->id)->where('active', true)->first();

            if ($product === null) {
                throw ValidationException::withMessages(['product_id' => __('pos.product_unavailable')]);
            }

            return InventoryMovement::create([
                'store_id' => $store->id,
                'register_id' => null,
                'product_id' => $product->id,
                'user_id' => $user->id,
                'type' => 'adjustment',
                'quantity' => $quantity,
                'notes' => $notes,
                'occurred_at' => now(),
            ]);
        });
    }
}
