<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use App\Support\Like;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property string $id
 * @property string|null $category_id
 * @property string|null $parent_id A product with variants groups them and is not sold itself.
 * @property string|null $barcode
 * @property string|null $sku
 * @property string $name
 * @property string|null $description
 * @property string|null $image_path
 * @property string $unit
 * @property int $price_cents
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
#[Fillable(['category_id', 'parent_id', 'barcode', 'sku', 'name', 'description', 'image_path', 'unit', 'price_cents', 'tax_rate', 'sat_product_code', 'sat_unit_code', 'ieps_rate', 'active'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasUuids, SoftDeletes, Syncable;

    public const UNITS = ['piece', 'kg', 'g', 'liter', 'meter', 'box'];

    public const WHOLE_UNITS = ['piece', 'box'];

    /** Pieces and boxes are counted whole; other units accept up to three decimals. */
    public static function requiresWholeQuantity(?string $unit, float $quantity): bool
    {
        return in_array($unit, self::WHOLE_UNITS, true) && floor($quantity) !== $quantity;
    }

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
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

    /** @return BelongsTo<Product, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    /** @return HasMany<Product, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(Product::class, 'parent_id')->orderBy('name');
    }

    /** @return HasMany<ProductKitItem, $this> */
    public function kitItems(): HasMany
    {
        return $this->hasMany(ProductKitItem::class, 'kit_id');
    }

    /**
     * Stock moved by this quantity (thousandths): each component of a kit, or the product itself.
     *
     * @return array<string, int> Product id => thousandths.
     */
    public function stockLines(int $quantity): array
    {
        if ($this->kitItems->isEmpty()) {
            return [$this->id => $quantity];
        }

        return $this->kitItems
            ->mapWithKeys(fn (ProductKitItem $item) => [$item->component_id => (int) round($quantity * $item->quantity / 1000)])
            ->all();
    }

    /**
     * Products that hold their own stock: not kits (their components move) nor parents (their variants do).
     *
     * @param  Builder<Product>  $query
     */
    public function scopeStockable(Builder $query): void
    {
        $query->whereDoesntHave('kitItems')->whereDoesntHave('variants');
    }

    /**
     * Exact barcode or SKU first, then name matches.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query
            ->where(fn (Builder $query) => $query
                ->where('products.barcode', $search)
                ->orWhere('products.sku', $search)
                ->orWhereRaw("products.name like ? escape '!'", [Like::contains($search)]))
            ->orderByRaw('case when products.barcode = ? or products.sku = ? then 0 else 1 end', [$search, $search]);
    }

    /** Public URL of the product photo, or null when it has none. */
    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /** @return HasMany<ProductPriceTier, $this> */
    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('min_quantity');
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
        $storeId = $store instanceof Store ? $store->id : $store;
        // A sale preloads its store's prices: no query per line.
        $override = $this->relationLoaded('storePrices')
            ? $this->storePrices->firstWhere('store_id', $storeId)?->price_cents
            : $this->storePrices()->where('store_id', $storeId)->value('price_cents');

        return $override !== null ? (int) $override : $this->price_cents;
    }

    /** Unit price for a line: the highest wholesale tier the quantity (thousandths) reaches, else the store price. */
    public function unitPriceFor(Store|string $store, int $quantity): int
    {
        $tier = $this->priceTiers->last(fn (ProductPriceTier $tier) => $quantity >= $tier->min_quantity);

        return $tier->price_cents ?? $this->priceAt($store);
    }
}
