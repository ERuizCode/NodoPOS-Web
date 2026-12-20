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
 * @property string $store_id
 * @property string|null $register_id
 * @property string|null $supplier_id
 * @property string $user_id
 * @property string|null $supplier_invoice
 * @property Carbon $purchased_at
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property string $status
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'store_id', 'register_id', 'supplier_id', 'user_id', 'supplier_invoice', 'purchased_at',
    'subtotal_cents', 'tax_cents', 'total_cents', 'status', 'notes',
])]
class Purchase extends Model
{
    use HasUuids;

    public const STATUSES = ['recorded', 'cancelled'];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'datetime',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
        ];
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

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PurchaseItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    /** @return MorphMany<InventoryMovement, $this> */
    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'source');
    }
}
