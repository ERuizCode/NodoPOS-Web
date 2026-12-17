<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductStore;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductService
{
    public function __construct(private ProductImageService $images) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array{store_id: string, price: string|null, min_stock: string}>|null  $storePrices
     * @param  array<int, array{min_quantity: int, price_cents: int}>|null  $priceTiers  Null leaves the tiers as they are.
     * @param  array<int, array{component_id: string, quantity: int}>|null  $kitItems  Null leaves the components as they are.
     */
    public function save(Product $product, array $attributes, ?array $storePrices, ?UploadedFile $image = null, bool $removeImage = false, ?array $priceTiers = null, ?array $kitItems = null): Product
    {
        $oldPath = $product->image_path;
        $newPath = null;

        try {
            return DB::transaction(function () use ($product, $attributes, $storePrices, $image, $removeImage, $priceTiers, $kitItems, $oldPath, &$newPath) {
                $product->fill($attributes);

                if ($removeImage) {
                    $product->image_path = null;
                }
                if ($image !== null) {
                    $newPath = $this->images->store($image);
                    $product->image_path = $newPath;
                }

                $product->save();

                if ($kitItems !== null) {
                    $product->kitItems()->delete();
                    $product->kitItems()->createMany($kitItems);
                }

                if ($priceTiers !== null) {
                    $product->priceTiers()->delete();
                    $product->priceTiers()->createMany($priceTiers);
                }

                if ($storePrices !== null) {
                    foreach ($storePrices as $entry) {
                        $price = $entry['price'] ?? null;

                        $storePrice = ProductStore::withTrashed()->updateOrCreate(
                            ['product_id' => $product->id, 'store_id' => $entry['store_id']],
                            [
                                'price_cents' => $price === null ? null : Money::toCents($price),
                                'min_stock' => Money::toThousandths($entry['min_stock']),
                            ],
                        );

                        if ($storePrice->trashed()) {
                            $storePrice->restore();
                        }
                    }
                }

                if ($oldPath !== null && $oldPath !== $product->image_path) {
                    // Delete only after the commit so a rolled-back save keeps the current photo.
                    DB::afterCommit(function () use (&$newPath, $oldPath) {
                        $newPath = null;
                        $this->images->delete($oldPath);
                    });
                }

                return $product;
            });
        } catch (Throwable $exception) {
            if ($newPath !== null) {
                $this->images->delete($newPath);
            }

            throw $exception;
        }
    }
}
