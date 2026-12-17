<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A wholesale price that applies from a minimum quantity of a sale line.
 *
 * @property string $id
 * @property string $product_id
 * @property int $min_quantity Thousandths.
 * @property int $price_cents
 */
#[Fillable(['min_quantity', 'price_cents'])]
class ProductPriceTier extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'min_quantity' => 'integer',
            'price_cents' => 'integer',
        ];
    }
}
