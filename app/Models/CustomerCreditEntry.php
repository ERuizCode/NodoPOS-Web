<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * One change to a customer's credit balance; positive amounts increase what the customer owes.
 *
 * @property string $id
 * @property string $customer_id
 * @property string $store_id
 * @property string $user_id
 * @property string|null $register_opening_id
 * @property string $type
 * @property int $amount_cents
 * @property Carbon $occurred_at
 */
#[Fillable(['customer_id', 'store_id', 'user_id', 'register_opening_id', 'type', 'amount_cents', 'occurred_at'])]
class CustomerCreditEntry extends Model
{
    use HasUuids;

    public const TYPES = ['sale', 'payment', 'return', 'cancellation'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
