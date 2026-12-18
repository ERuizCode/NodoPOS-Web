<?php

namespace App\Http\Requests\Pos;

use App\Models\Sale;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReturnSaleRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $sale = $this->route('sale');

        return $sale instanceof Sale && $this->user()->can('return', $sale);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'items' => ['required', 'array'],
            'items.*.sale_item_id' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999', 'decimal:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => __('sales.return_reason'),
            'items.*.quantity' => __('sales.return_quantity'),
        ];
    }

    /**
     * Pieces and boxes come back whole, as they were sold.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $sale = $this->route('sale');

            if ($validator->errors()->isNotEmpty() || ! $sale instanceof Sale) {
                return;
            }

            $units = $sale->items()
                ->join('products', 'products.id', '=', 'sale_items.product_id')
                ->pluck('products.unit', 'sale_items.id');

            foreach ($this->input('items') as $index => $item) {
                $quantity = (float) $item['quantity'];

                if (in_array($units->get($item['sale_item_id']), ['piece', 'box'], true) && floor($quantity) !== $quantity) {
                    $validator->errors()->add("items.$index.quantity", __('pos.whole_quantity'));
                }
            }
        }];
    }

    /**
     * @return array<int, array{sale_item_id: string, quantity: int}>
     */
    public function items(): array
    {
        return array_map(fn (array $item) => [
            'sale_item_id' => (string) $item['sale_item_id'],
            'quantity' => Money::toThousandths($item['quantity']),
        ], $this->validated('items'));
    }
}
