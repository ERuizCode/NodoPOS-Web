<?php

namespace App\Http\Requests\Admin;

use App\Models\Register;
use App\Models\Sale;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $register = $this->route('register');

        return $register instanceof Register
            ? $this->user()->can('update', $register)
            : $this->user()->can('create', Register::class);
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
            'store_id' => [
                'required',
                'uuid',
                Rule::exists('stores', 'id')->withoutTrashed(),
            ],
            'code' => [
                'required',
                'string',
                'max:20',
                'alpha_dash',
                // The database unique index includes soft-deleted registers, so no withoutTrashed() here.
                Rule::unique('registers', 'code')
                    ->where('store_id', $this->input('store_id'))
                    ->ignore($this->route('register')),
            ],
            'name' => ['required', 'string', 'max:255'],
            'active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $register = $this->route('register');

            // Receipts already printed carry the code, so it freezes once the register has sales.
            if ($register instanceof Register && Sale::query()->where('register_id', $register->id)->exists() && strtoupper((string) $this->input('code')) !== $register->code) {
                $validator->errors()->add('code', __('registers.code_locked'));
            }
        }];
    }
}
