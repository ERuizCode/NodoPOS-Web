<?php

namespace App\Http\Requests\Inventory;

use App\Models\Product;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveInventoryCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('count'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'max:500'],
            'lines.*.product_id' => ['required', 'uuid', 'distinct'],
            'lines.*.counted' => ['nullable', 'numeric', 'between:0,999999', 'decimal:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['lines.*.counted' => __('inventory_counts.counted')];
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

            $lines = $this->validated('lines');
            $units = Product::query()->whereIn('id', array_column($lines, 'product_id'))->pluck('unit', 'id');

            foreach ($lines as $index => $line) {
                $counted = $line['counted'] ?? null;

                if ($counted !== null && in_array($units[$line['product_id']] ?? null, ['piece', 'box'], true)
                    && floor((float) $counted) !== (float) $counted) {
                    $validator->errors()->add("lines.$index.counted", __('pos.whole_quantity'));
                }
            }
        }];
    }

    /** @return array<string, int|null> product id => counted thousandths (null removes the line) */
    public function lines(): array
    {
        $lines = [];

        foreach ($this->validated('lines') as $line) {
            $counted = $line['counted'] ?? null;
            $lines[(string) $line['product_id']] = $counted === null || $counted === '' ? null : Money::toThousandths($counted);
        }

        return $lines;
    }
}
