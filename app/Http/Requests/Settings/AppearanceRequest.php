<?php

namespace App\Http\Requests\Settings;

use App\Services\AppearanceService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AppearanceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (AppearanceService::OPTIONS as $key => $options) {
            $rules[$key] = ['sometimes', Rule::in($options)];
        }

        $rules['accent'] = ['sometimes', 'string', 'regex:/^(neutral|blue|green|violet|pink|orange|red|brown|#[0-9a-fA-F]{6})$/'];
        $rules['tabs_accent'] = ['sometimes', 'string', 'regex:/^(same|neutral|blue|green|violet|pink|orange|red|brown|#[0-9a-fA-F]{6})$/'];

        return $rules;
    }

    /**
     * Validated values with the accent in lowercase.
     *
     * @return array<string, string>
     */
    public function appearance(): array
    {
        return array_map('strtolower', $this->validated());
    }
}
