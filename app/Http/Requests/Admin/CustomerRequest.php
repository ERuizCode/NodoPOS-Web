<?php

namespace App\Http\Requests\Admin;

use App\Models\Customer;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

class CustomerRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer
            ? $this->user()->can('update', $customer)
            : $this->user()->can('create', Customer::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'credit_limit' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['credit_limit' => __('credit.limit')];
    }

    /**
     * Validated customer attributes; the credit limit only changes for users who manage credit.
     *
     * @return array<string, mixed>
     */
    public function customerAttributes(): array
    {
        $attributes = Arr::except($this->validated(), ['credit_limit']);

        if ($this->user()->can('manage credit') && $this->has('credit_limit')) {
            $attributes['credit_limit_cents'] = Money::toCents($this->validated('credit_limit') ?? 0);
        }

        return $attributes;
    }
}
