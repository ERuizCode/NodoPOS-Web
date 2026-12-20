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
 * A physical count of a store's shelf; applying it adjusts stock to the counted quantities.
 *
 * @property string $id
 * @property string $store_id
 * @property string $user_id
 * @property string|null $category_id
 * @property string $status
 * @property string|null $notes
 * @property string|null $applied_by
 * @property Carbon|null $applied_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['store_id', 'user_id', 'category_id', 'status', 'notes', 'applied_by', 'applied_at'])]
class InventoryCount extends Model
{
    use HasUuids;

    public const STATUSES = ['open', 'applied', 'cancelled'];

    protected function casts(): array
    {
        return ['applied_at' => 'datetime'];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function appliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    /** @return HasMany<InventoryCountItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InventoryCountItem::class);
    }

    /** @return MorphMany<InventoryMovement, $this> */
    public function movements(): MorphMany
    {
        return $this->morphMany(InventoryMovement::class, 'source');
    }
}
