<?php

namespace App\Http\Requests\Inventory;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', StockTransfer::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $activeStore = Rule::exists('stores', 'id')->withoutTrashed()->where('active', true);

        return [
            'from_store_id' => ['required', 'uuid', $activeStore],
            'to_store_id' => ['required', 'uuid', 'different:from_store_id', $activeStore],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'uuid', 'distinct', Rule::exists('products', 'id')->withoutTrashed()->where('active', true)],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999', 'decimal:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'from_store_id' => __('transfers.from'),
            'to_store_id' => __('transfers.to'),
            'notes' => __('inventory.notes'),
            'items' => __('purchases.items'),
            'items.*.product_id' => __('purchases.product'),
            'items.*.quantity' => __('purchases.quantity'),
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

            // Sending needs access to the origin; the destination may be any active store.
            if (! $this->user()->canAccessStore((string) $this->input('from_store_id'))) {
                $validator->errors()->add('from_store_id', __('common.store_not_allowed'));
            }

            $units = Product::query()->stockable()->whereIn('id', array_column($this->input('items'), 'product_id'))->pluck('unit', 'id');

            foreach ($this->input('items') as $index => $item) {
                $quantity = (float) $item['quantity'];

                if (! $units->has($item['product_id']) && ! $validator->errors()->has("items.$index.product_id")) {
                    $validator->errors()->add("items.$index.product_id", __('products.not_stockable'));
                }

                if (in_array($units->get($item['product_id']), ['piece', 'box'], true) && floor($quantity) !== $quantity) {
                    $validator->errors()->add("items.$index.quantity", __('pos.whole_quantity'));
                }
            }
        }];
    }

    /**
     * @return array<int, array{product_id: string, quantity: int}>
     */
    public function items(): array
    {
        return array_map(fn (array $item): array => [
            'product_id' => (string) $item['product_id'],
            'quantity' => Money::toThousandths($item['quantity']),
        ], array_values($this->validated('items')));
    }
}
