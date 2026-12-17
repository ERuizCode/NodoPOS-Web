<?php

namespace App\Http\Requests\Inventory;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreAdjustmentRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', InventoryMovement::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'uuid', Rule::exists('stores', 'id')->withoutTrashed()->where('active', true)],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')->withoutTrashed()->where('active', true)],
            'quantity' => ['required', 'numeric', 'between:-999999,999999', 'decimal:0,3'],
            'notes' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_id' => __('inventory.store'),
            'product_id' => __('pos.product'),
            'quantity' => __('inventory.quantity'),
            'notes' => __('inventory.notes'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $quantity = (float) $this->input('quantity');

            if ($quantity === 0.0) {
                $validator->errors()->add('quantity', __('inventory.quantity_not_zero'));
            }

            $unit = Product::query()->whereKey($this->input('product_id'))->value('unit');

            if (in_array($unit, ['piece', 'box'], true) && floor($quantity) !== $quantity) {
                $validator->errors()->add('quantity', __('pos.whole_quantity'));
            }

            if (! $this->user()->canAccessStore((string) $this->input('store_id'))) {
                $validator->errors()->add('store_id', __('common.store_not_allowed'));
            }
        }];
    }

    /** Quantity in thousandths. */
    public function thousandths(): int
    {
        return Money::toThousandths($this->validated('quantity'));
    }
}
