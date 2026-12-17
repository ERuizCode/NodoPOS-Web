<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $stock_transfer_id
 * @property string $product_id
 * @property int $quantity_sent
 * @property int|null $quantity_received
 */
#[Fillable(['product_id', 'quantity_sent', 'quantity_received'])]
class StockTransferItem extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return ['quantity_sent' => 'integer', 'quantity_received' => 'integer'];
    }

    /** @return BelongsTo<StockTransfer, $this> */
    public function stockTransfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
