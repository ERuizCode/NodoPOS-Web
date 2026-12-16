<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductStore;
use Illuminate\Support\Facades\DB;

class ProductService
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array{store_id: string, price: string|null, min_stock: string}>|null  $storePrices
     */
    public function save(Product $product, array $attributes, ?array $storePrices): Product
    {
        return DB::transaction(function () use ($product, $attributes, $storePrices) {
            $product->fill($attributes);
            $product->save();

            if ($storePrices !== null) {
                foreach ($storePrices as $entry) {
                    $price = $entry['price'] ?? null;

                    $storePrice = ProductStore::withTrashed()->updateOrCreate(
                        ['product_id' => $product->id, 'store_id' => $entry['store_id']],
                        [
                            'price_cents' => $price === null ? null : (int) round((float) $price * 100),
                            'min_stock' => (int) round((float) $entry['min_stock'] * 1000),
                        ],
                    );

                    if ($storePrice->trashed()) {
                        $storePrice->restore();
                    }
                }
            }

            return $product;
        });
    }
}
