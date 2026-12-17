<?php

namespace App\Http\Requests\Pos;

use App\Models\Sale;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CancelSaleRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $sale = $this->route('sale');

        return $sale instanceof Sale && $this->user()->can('cancel', $sale);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => __('sales.cancel_reason')];
    }
}
