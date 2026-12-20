<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $sale_id
 * @property string $product_id
 * @property string $product_name
 * @property int $quantity Thousandths.
 * @property int $unit_price_cents
 * @property int|null $list_price_cents Regular price when sold (before wholesale); null on older and synced sales.
 * @property int $discount_cents
 * @property int $tax_rate
 * @property int $ieps_rate
 * @property int $tax_cents
 * @property int $line_total_cents
 * @property array<string, int>|null $kit_components Component id => thousandths per kit unit, as sold.
 * @property-read int|string|null $returned_quantity withSum alias loaded by SaleReturnService.
 * @property-read int|string|null $returned_total_cents withSum alias loaded by SaleReturnService.
 * @property-read int|string|null $returned_tax_cents withSum alias loaded by SaleReturnService.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sale_id', 'product_id', 'product_name', 'quantity', 'unit_price_cents', 'list_price_cents',
    'discount_cents', 'tax_rate', 'ieps_rate', 'tax_cents', 'line_total_cents', 'kit_components',
])]
class SaleItem extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'list_price_cents' => 'integer',
            'unit_price_cents' => 'integer',
            'discount_cents' => 'integer',
            'tax_rate' => 'integer',
            'ieps_rate' => 'integer',
            'tax_cents' => 'integer',
            'line_total_cents' => 'integer',
            'kit_components' => 'array',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Stock this line moves for a quantity (thousandths): the kit components it was sold with,
     * else the product's current recipe (sales from before the snapshot), else the product itself.
     *
     * @return array<string, int> Product id => thousandths.
     */
    public function stockLines(int $quantity, ?Product $product): array
    {
        if ($this->kit_components !== null) {
            return array_map(fn (int $perKit) => (int) round($quantity * $perKit / 1000), $this->kit_components);
        }

        return $product?->stockLines($quantity) ?? [$this->product_id => $quantity];
    }

    /** @return HasMany<SaleReturnItem, $this> */
    public function returnItems(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }
}
