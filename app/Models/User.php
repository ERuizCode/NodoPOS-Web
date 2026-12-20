<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $locale
 * @property bool $active
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $pin_hash
 * @property array<string, string>|null $appearance
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $change_number
 */
#[Fillable(['name', 'email', 'password', 'locale', 'active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'change_number', 'pin_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasUuids, Notifiable, SoftDeletes, Syncable;

    public const ADMIN_ROLE = 'admin';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'appearance' => 'array',
        ];
    }

    /** @return BelongsToMany<Store, $this> */
    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class)->withTimestamps();
    }

    /** Whether the user has the admin role; Gate::before lets admins do everything. */
    public function isAdmin(): bool
    {
        return $this->hasRole(self::ADMIN_ROLE);
    }

    // Whoever manages stores (admin through Gate::before) sees every store; the rest only their assigned ones.
    public function canAccessAllStores(): bool
    {
        return $this->can('manage stores');
    }

    /** The register session this user left open, if any: it has to be closed (cash counted) before deactivating or deleting them. */
    public function openRegisterSession(): ?RegisterOpening
    {
        return RegisterOpening::query()->openFor($this)->with('register:id,code,name')->first();
    }

    public function canAccessStore(Store|string $store): bool
    {
        if ($this->canAccessAllStores()) {
            return true;
        }

        $storeId = $store instanceof Store ? $store->id : $store;

        return $this->stores()->whereKey($storeId)->exists();
    }

    /**
     * Active and trashed stores are not filtered here; callers do that.
     *
     * @return Builder<Store>
     */
    public function accessibleStores(): Builder
    {
        return $this->canAccessAllStores()
            ? Store::query()
            : Store::query()->whereIn('id', $this->stores()->select('stores.id'));
    }

    /**
     * Syncs the stores and bumps the user change_number so the pivot travels in the pull.
     *
     * @param  array<int, string>  $storeIds
     */
    public function assignStores(array $storeIds): void
    {
        DB::transaction(function () use ($storeIds) {
            $this->stores()->sync($storeIds);
            $this->markChanged();
        });
    }
}
