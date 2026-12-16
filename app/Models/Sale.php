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
 * @property string $register_id
 * @property string $user_id
 * @property string|null $customer_id
 * @property string|null $register_opening_id
 * @property string $receipt_number
 * @property int $sequence
 * @property Carbon $sold_at
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property string $status
 * @property Carbon|null $cancelled_at
 * @property string|null $cancelled_by
 * @property string|null $cancellation_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'store_id', 'register_id', 'user_id', 'customer_id', 'register_opening_id', 'receipt_number', 'sequence', 'sold_at',
    'subtotal_cents', 'discount_cents', 'tax_cents', 'total_cents',
    'status', 'cancelled_at', 'cancelled_by', 'cancellation_reason',
])]
class Sale extends Model
{
    use HasUuids;

    public const STATUSES = ['completed', 'cancelled'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'sold_at' => 'datetime',
            'subtotal_cents' => 'integer',
            'discount_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Per-register receipt number, e.g. T01-C02-000153. */
    public static function receiptNumber(Store $store, Register $register, int $sequence): string
    {
        return sprintf('%s-%s-%06d', $store->code, $register->code, $sequence);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function registerOpening(): BelongsTo
    {
        return $this->belongsTo(RegisterOpening::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'source');
    }
}
