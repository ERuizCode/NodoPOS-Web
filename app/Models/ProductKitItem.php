<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One component of a kit.
 *
 * @property string $id
 * @property string $kit_id
 * @property string $component_id
 * @property int $quantity Thousandths of the component per unit of the kit.
 */
#[Fillable(['component_id', 'quantity'])]
class ProductKitItem extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function component(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_id')->withTrashed();
    }
}
