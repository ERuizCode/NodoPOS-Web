<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $inventory_count_id
 * @property string $product_id
 * @property int $counted_quantity Thousandths.
 * @property int|null $expected_quantity Stock when the count was applied.
 * @property int|null $difference counted − expected.
 */
#[Fillable(['inventory_count_id', 'product_id', 'counted_quantity', 'expected_quantity', 'difference'])]
class InventoryCountItem extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'counted_quantity' => 'integer',
            'expected_quantity' => 'integer',
            'difference' => 'integer',
        ];
    }

    /** @return BelongsTo<InventoryCount, $this> */
    public function inventoryCount(): BelongsTo
    {
        return $this->belongsTo(InventoryCount::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
