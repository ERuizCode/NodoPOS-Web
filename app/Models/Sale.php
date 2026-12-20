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
 * @property string|null $discount_authorized_by
 * @property string|null $cancellation_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'store_id', 'register_id', 'user_id', 'customer_id', 'register_opening_id', 'discount_authorized_by', 'receipt_number', 'sequence', 'sold_at',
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

    /**
     * A sale is cancelled only while its register session is open: the cancelled cash leaves that same drawer.
     * Later, a return books the refund in the session that is open then. Synced sales carry no session.
     */
    public function sessionStillOpen(): bool
    {
        return $this->register_opening_id === null
            || $this->registerOpening()->open()->exists();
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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** @return BelongsTo<User, $this> */
    public function discountAuthorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_authorized_by');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<RegisterOpening, $this> */
    public function registerOpening(): BelongsTo
    {
        return $this->belongsTo(RegisterOpening::class);
    }

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** @return HasMany<SalePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /** @return HasMany<SaleReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    // Scoped route-model binding for {saleReturn} derives the relation name "saleReturns".
    /** @return HasMany<SaleReturn, $this> */
    public function saleReturns(): HasMany
    {
        return $this->returns();
    }

    /** @return MorphMany<InventoryMovement, $this> */
    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'source');
    }
}
