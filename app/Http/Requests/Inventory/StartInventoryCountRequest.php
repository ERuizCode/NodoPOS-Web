<?php

namespace App\Http\Requests\Inventory;

use App\Models\InventoryCount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartInventoryCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', InventoryCount::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'uuid', Rule::exists('stores', 'id')->withoutTrashed()->where('active', true)],
            'category_id' => ['nullable', 'uuid', Rule::exists('categories', 'id')->withoutTrashed()],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_id' => __('inventory.store'),
            'category_id' => __('inventory.category'),
            'notes' => __('inventory.notes'),
        ];
    }
}
