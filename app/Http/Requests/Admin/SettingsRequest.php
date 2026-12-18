<?php

namespace App\Http\Requests\Admin;

use App\Http\Middleware\SetLocale;
use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', Setting::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['nullable', 'string', 'max:120'],
            'receipt_header' => ['nullable', 'string', 'max:300'],
            'receipt_footer' => ['nullable', 'string', 'max:300'],
            'default_tax_rate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'default_locale' => ['required', Rule::in(SetLocale::locales())],
        ];
    }

    /**
     * Validated values in their stored form (the tax rate in basis points).
     *
     * @return array<string, string|null>
     */
    public function settings(): array
    {
        $data = $this->validated();
        $data['default_tax_rate'] = (string) (int) round((float) $data['default_tax_rate'] * 100);

        return $data;
    }
}
