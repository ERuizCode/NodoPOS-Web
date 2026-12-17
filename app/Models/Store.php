<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $tax_id
 * @property string $locale
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $change_number
 */
#[Fillable(['code', 'name', 'address', 'phone', 'tax_id', 'legal_name', 'tax_regime', 'postal_code', 'locale', 'active'])]
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory, HasUuids, SoftDeletes, Syncable;

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function getLabelAttribute(): string
    {
        return "{$this->code} - {$this->name}";
    }

    /** @return HasMany<Register, $this> */
    public function registers(): HasMany
    {
        return $this->hasMany(Register::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /** @return HasMany<ProductStore, $this> */
    public function productPrices(): HasMany
    {
        return $this->hasMany(ProductStore::class);
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
