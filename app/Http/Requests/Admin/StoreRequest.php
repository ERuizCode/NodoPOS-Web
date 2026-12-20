<?php

namespace App\Http\Requests\Admin;

use App\Http\Middleware\SetLocale;
use App\Models\Store;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $store = $this->route('store');

        return $store instanceof Store
            ? $this->user()->can('update', $store)
            : $this->user()->can('create', Store::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper($this->input('code'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:20',
                'alpha_dash',
                // The database unique index includes soft-deleted stores, so no withoutTrashed() here.
                Rule::unique('stores', 'code')->ignore($this->route('store')),
            ],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'tax_id' => ['nullable', 'string', 'max:20'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_regime' => ['nullable', 'regex:/^\d{3}$/'],
            'postal_code' => ['nullable', 'regex:/^\d{5}$/'],
            'locale' => ['required', Rule::in(SetLocale::locales())],
            'active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'legal_name' => __('cfdi.legal_name'),
            'tax_regime' => __('cfdi.tax_regime'),
            'postal_code' => __('cfdi.postal_code'),
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $store = $this->route('store');

            // Receipts already printed carry the code, so it freezes once the store has sales.
            if ($store instanceof Store && $store->sales()->exists() && strtoupper((string) $this->input('code')) !== $store->code) {
                $validator->errors()->add('code', __('stores.code_locked'));
            }
        }];
    }
}
