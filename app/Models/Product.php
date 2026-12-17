<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $category_id
 * @property string|null $barcode
 * @property string|null $sku
 * @property string $name
 * @property string|null $description
 * @property string|null $image_path
 * @property string $unit
 * @property int $price_cents
 * @property int|null $wholesale_price_cents
 * @property int|null $wholesale_min_quantity
 * @property int $tax_rate Basis points (1600 = 16 %).
 * @property string|null $sat_product_code
 * @property string|null $sat_unit_code
 * @property int $ieps_rate Basis points, included in the price.
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $change_number
 */
#[Fillable(['category_id', 'barcode', 'sku', 'name', 'description', 'image_path', 'unit', 'price_cents', 'wholesale_price_cents', 'wholesale_min_quantity', 'tax_rate', 'sat_product_code', 'sat_unit_code', 'ieps_rate', 'active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUuids, SoftDeletes, Syncable;

    public const UNITS = ['piece', 'kg', 'g', 'liter', 'meter', 'box'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'wholesale_price_cents' => 'integer',
            'wholesale_min_quantity' => 'integer',
            'tax_rate' => 'integer',
            'ieps_rate' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ProductStore, $this> */
    public function storePrices(): HasMany
    {
        return $this->hasMany(ProductStore::class);
    }

    /** @return HasMany<InventoryMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    /** Stock in thousandths: sum of the store's movements. */
    public function stockAt(Store|string $store): int
    {
        // shortcut: sums on every call, cache when there are many movements
        return (int) $this->movements()
            ->where('store_id', $store instanceof Store ? $store->id : $store)
            ->sum('quantity');
    }

    /** Effective price in cents at a store: the store override when set, otherwise the base price. */
    public function priceAt(Store|string $store): int
    {
        $override = $this->storePrices()
            ->where('store_id', $store instanceof Store ? $store->id : $store)
            ->value('price_cents');

        return $override !== null ? (int) $override : $this->price_cents;
    }

    /** Unit price for a line: the wholesale price once the quantity (thousandths) reaches its minimum. */
    public function unitPriceFor(Store|string $store, int $quantity): int
    {
        return $this->wholesale_price_cents !== null && $this->wholesale_min_quantity !== null && $quantity >= $this->wholesale_min_quantity
            ? $this->wholesale_price_cents
            : $this->priceAt($store);
    }
}
