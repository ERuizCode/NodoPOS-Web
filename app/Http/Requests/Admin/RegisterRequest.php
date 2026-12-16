<?php

namespace App\Http\Requests\Admin;

use App\Models\Register;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
}
