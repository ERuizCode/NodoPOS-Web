<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $store_id
 * @property string $register_id
 * @property string $register_opening_id
 * @property string $user_id
 * @property string $type
 * @property int $amount_cents Positive.
 * @property string $reason
 * @property Carbon $occurred_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['store_id', 'register_id', 'register_opening_id', 'user_id', 'type', 'amount_cents', 'reason', 'occurred_at'])]
class CashMovement extends Model
{
    use HasUuids;

    public const TYPES = ['in', 'out'];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'occurred_at' => 'datetime',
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
}
