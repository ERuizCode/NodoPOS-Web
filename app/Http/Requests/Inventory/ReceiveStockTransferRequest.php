<?php

namespace App\Http\Requests\Inventory;

use App\Models\StockTransfer;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReceiveStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('receive', $this->transfer());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'max:200'],
            'items.*.id' => ['required', 'uuid', 'distinct'],
            'items.*.received' => ['required', 'numeric', 'min:0', 'max:999999', 'decimal:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['items.*.received' => __('transfers.received')];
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

            $items = $this->transfer()->items()->with('product:id,unit')->get()->keyBy('id');

            // Every line is confirmed explicitly: a missing one is not taken as fully received.
            if ($this->transfer()->status === 'sent' && array_diff($items->keys()->all(), array_column($this->input('items'), 'id')) !== []) {
                $validator->errors()->add('items', __('transfers.missing_items'));
            }

            foreach ($this->input('items') as $index => $line) {
                $item = $items->get($line['id']);

                if ($item === null) {
                    $validator->errors()->add("items.$index.received", __('transfers.invalid_item'));

                    continue;
                }

                $quantity = (float) $line['received'];

                if (Money::toThousandths($quantity) > $item->quantity_sent) {
                    $validator->errors()->add("items.$index.received", __('transfers.too_many'));
                }

                if (in_array($item->product->unit, ['piece', 'box'], true) && floor($quantity) !== $quantity) {
                    $validator->errors()->add("items.$index.received", __('pos.whole_quantity'));
                }
            }
        }];
    }

    /**
     * @return array<string, int> item id => received thousandths
     */
    public function received(): array
    {
        return $this->safe()->collect('items')
            ->mapWithKeys(fn (array $line) => [(string) $line['id'] => Money::toThousandths($line['received'])])
            ->all();
    }

    private function transfer(): StockTransfer
    {
        /** @var StockTransfer */
        return $this->route('transfer');
    }
}
