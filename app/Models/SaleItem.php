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
 * @property int $discount_cents
 * @property int $tax_rate
 * @property int $ieps_rate
 * @property int $tax_cents
 * @property int $line_total_cents
 * @property-read int|string|null $returned_quantity withSum alias loaded by SaleReturnService.
 * @property-read int|string|null $returned_total_cents withSum alias loaded by SaleReturnService.
 * @property-read int|string|null $returned_tax_cents withSum alias loaded by SaleReturnService.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sale_id', 'product_id', 'product_name', 'quantity', 'unit_price_cents',
    'discount_cents', 'tax_rate', 'ieps_rate', 'tax_cents', 'line_total_cents',
])]
class SaleItem extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_cents' => 'integer',
            'discount_cents' => 'integer',
            'tax_rate' => 'integer',
            'ieps_rate' => 'integer',
            'tax_cents' => 'integer',
            'line_total_cents' => 'integer',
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

    /** @return HasMany<SaleReturnItem, $this> */
    public function returnItems(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }
}
