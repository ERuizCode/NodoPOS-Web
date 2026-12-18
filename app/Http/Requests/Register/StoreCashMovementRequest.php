<?php

namespace App\Http\Requests\Register;

use App\Models\CashMovement;
use App\Models\RegisterOpening;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCashMovementRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $opening = $this->route('opening');
        $user = $this->user();

        return $opening instanceof RegisterOpening
            && $user->can('manage cash')
            && $opening->user_id === $user->id
            && $user->canAccessStore($opening->store_id);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(CashMovement::TYPES)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999', 'decimal:0,2'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => __('cash_movements.type'),
            'amount' => __('cash_movements.amount'),
            'reason' => __('cash_movements.reason'),
        ];
    }

    public function amountCents(): int
    {
        return Money::toCents($this->validated('amount'));
    }
}
