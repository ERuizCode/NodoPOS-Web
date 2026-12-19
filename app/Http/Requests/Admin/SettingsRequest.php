<?php

namespace App\Http\Requests\Admin;

use App\Http\Middleware\SetLocale;
use App\Models\Setting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'logo_type' => ['required', Rule::in(['nodopos', 'initials', 'icon', 'image'])],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'out_of_stock' => ['required', Rule::in(['warn', 'block'])],
            'receipt_print' => ['required', Rule::in(['ask', 'always', 'never'])],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->input('logo_type') === 'image' && ! $this->hasFile('logo') && ! Setting::values()['logo_path']) {
                    $validator->errors()->add('logo', __('business.logo_required'));
                }
            },
        ];
    }

    /**
     * Validated values in their stored form (the tax rate in basis points); the logo file is handled by the controller.
     *
     * @return array<string, string|null>
     */
    public function settings(): array
    {
        $data = $this->safe()->except('logo');
        $data['default_tax_rate'] = (string) (int) round((float) $data['default_tax_rate'] * 100);

        return $data;
    }
}
