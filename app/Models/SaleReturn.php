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
 * @property string $id
 * @property string $sale_id
 * @property string $store_id
 * @property string $register_id
 * @property string $register_opening_id
 * @property string $user_id
 * @property Carbon $returned_at
 * @property string $reason
 * @property int $total_cents
 * @property int $credit_cents
 * @property int $tax_cents
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sale_id', 'store_id', 'register_id', 'register_opening_id', 'user_id',
    'returned_at', 'reason', 'total_cents', 'tax_cents', 'credit_cents',
])]
class SaleReturn extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'returned_at' => 'datetime',
            'total_cents' => 'integer',
            'credit_cents' => 'integer',
            'tax_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /** @return BelongsTo<Register, $this> */
    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class)->withTrashed();
    }

    /** @return BelongsTo<RegisterOpening, $this> */
    public function registerOpening(): BelongsTo
    {
        return $this->belongsTo(RegisterOpening::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SaleReturnItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    /** @return MorphMany<InventoryMovement, $this> */
    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'source');
    }
}
