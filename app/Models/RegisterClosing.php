<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $register_opening_id
 * @property string $store_id
 * @property string $register_id
 * @property string $user_id
 * @property int $expected_cash_cents
 * @property int $counted_cash_cents
 * @property int $difference_cents
 * @property int $sales_total_cents
 * @property int $cash_total_cents
 * @property int $card_total_cents
 * @property int $transfer_total_cents
 * @property int $cash_in_cents
 * @property int $cash_out_cents
 * @property int $refunds_cents
 * @property int $credit_payments_cents
 * @property Carbon $closed_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'register_opening_id', 'store_id', 'register_id', 'user_id',
    'expected_cash_cents', 'counted_cash_cents', 'difference_cents',
    'sales_total_cents', 'cash_total_cents', 'card_total_cents', 'transfer_total_cents',
    'cash_in_cents', 'cash_out_cents', 'refunds_cents', 'credit_payments_cents',
    'closed_at', 'notes',
])]
class RegisterClosing extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'expected_cash_cents' => 'integer',
            'counted_cash_cents' => 'integer',
            'difference_cents' => 'integer',
            'sales_total_cents' => 'integer',
            'cash_total_cents' => 'integer',
            'card_total_cents' => 'integer',
            'transfer_total_cents' => 'integer',
            'cash_in_cents' => 'integer',
            'cash_out_cents' => 'integer',
            'refunds_cents' => 'integer',
            'credit_payments_cents' => 'integer',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<RegisterOpening, $this> */
    public function registerOpening(): BelongsTo
    {
        return $this->belongsTo(RegisterOpening::class);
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
}
