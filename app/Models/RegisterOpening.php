<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $store_id
 * @property string $register_id
 * @property string $user_id
 * @property int $opening_float_cents
 * @property Carbon $opened_at
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['store_id', 'register_id', 'user_id', 'opening_float_cents', 'opened_at', 'status'])]
class RegisterOpening extends Model
{
    use HasUuids;

    public const STATUSES = ['open', 'closed'];

    protected function casts(): array
    {
        return [
            'opening_float_cents' => 'integer',
            'opened_at' => 'datetime',
        ];
    }

    /** @param Builder<RegisterOpening> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', 'open');
    }

    /** @param Builder<RegisterOpening> $query */
    public function scopeOpenFor(Builder $query, User $user): void
    {
        $query->open()->where('user_id', $user->id);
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

    /** @return HasOne<RegisterClosing, $this> */
    public function closing(): HasOne
    {
        return $this->hasOne(RegisterClosing::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<CashMovement, $this> */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    /** @return HasMany<SaleReturn, $this> */
    public function saleReturns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }
}
