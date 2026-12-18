<?php

namespace App\Http\Requests\Pos;

use App\Models\Sale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AuthorizeDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Sale::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supervisor_id' => ['required', 'uuid'],
            'pin' => ['required', 'string', 'regex:/^\d{4,6}\z/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'supervisor_id' => __('pos.supervisor'),
            'pin' => __('pin.pin'),
        ];
    }
}
