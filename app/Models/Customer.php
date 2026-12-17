<?php

namespace App\Models;

use App\Models\Concerns\Syncable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $name
 * @property string|null $tax_id
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property int $change_number
 * @property int $credit_limit_cents
 */
#[Fillable(['name', 'tax_id', 'legal_name', 'tax_regime', 'tax_postal_code', 'cfdi_use', 'email', 'phone', 'address', 'notes', 'credit_limit_cents'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasUuids, SoftDeletes, Syncable;

    protected function casts(): array
    {
        return ['credit_limit_cents' => 'integer'];
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<CustomerCreditEntry, $this> */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CustomerCreditEntry::class);
    }

    /** What the customer owes in cents (negative: money in the customer's favor). */
    public function creditBalance(): int
    {
        return (int) $this->creditEntries()->sum('amount_cents');
    }
}
