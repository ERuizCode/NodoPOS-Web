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
     */
    public function save(Product $product, array $attributes, ?array $storePrices, ?UploadedFile $image = null, bool $removeImage = false): Product
    {
        $oldPath = $product->image_path;
        $newPath = null;

        try {
            return DB::transaction(function () use ($product, $attributes, $storePrices, $image, $removeImage, $oldPath, &$newPath) {
                $product->fill($attributes);

                if ($removeImage) {
                    $product->image_path = null;
                }
                if ($image !== null) {
                    $newPath = $this->images->store($image);
                    $product->image_path = $newPath;
                }

                $product->save();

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
