<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Goods sent from one store to another: they leave the origin when sent and enter the destination when received.
 *
 * @property string $id
 * @property string $from_store_id
 * @property string $to_store_id
 * @property string $user_id
 * @property string $status
 * @property string|null $notes
 * @property Carbon $sent_at
 * @property string|null $received_by
 * @property Carbon|null $received_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['from_store_id', 'to_store_id', 'user_id', 'status', 'notes', 'sent_at', 'received_by', 'received_at'])]
class StockTransfer extends Model
{
    use HasUuids;

    public const STATUSES = ['sent', 'received', 'cancelled'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'received_at' => 'datetime'];
    }

    /** @return BelongsTo<Store, $this> */
    public function fromStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'from_store_id')->withTrashed();
    }

    /** @return BelongsTo<Store, $this> */
    public function toStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'to_store_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return HasMany<StockTransferItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    /** @return MorphMany<InventoryMovement, $this> */
    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'source');
    }
}
