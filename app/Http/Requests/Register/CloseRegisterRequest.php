<?php

namespace App\Http\Requests\Register;

use App\Models\RegisterOpening;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CloseRegisterRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $opening = $this->route('opening');

        return $opening instanceof RegisterOpening && $this->user()->can('close', $opening);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'counted_cash' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'counted_cash' => __('register_sessions.counted_cash'),
            'notes' => __('register_sessions.notes'),
        ];
    }

    public function countedCents(): int
    {
        return Money::toCents($this->validated('counted_cash'));
    }
}
