<?php

namespace App\Http\Requests\Register;

use App\Models\Register;
use App\Models\RegisterOpening;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OpenRegisterRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        return $this->user()->can('open', RegisterOpening::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'register_id' => [
                'required',
                'uuid',
                Rule::exists('registers', 'id')->withoutTrashed()->where('active', true),
            ],
            'opening_float' => ['required', 'decimal:0,2', 'min:0', 'max:9999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'register_id' => __('register_sessions.register'),
            'opening_float' => __('register_sessions.opening_float'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('register_id')) {
                return;
            }

            $store = $this->register()->store()->withTrashed()->first();

            if ($store === null || $store->trashed() || ! $store->active || ! $this->user()->canAccessStore($store)) {
                $validator->errors()->add('register_id', __('register_sessions.store_not_allowed'));
            }
        }];
    }

    public function register(): Register
    {
        return Register::query()->findOrFail((string) $this->input('register_id'));
    }

    public function floatCents(): int
    {
        return Money::toCents($this->validated('opening_float'));
    }
}
