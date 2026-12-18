<?php

namespace App\Http\Requests\Purchases;

use App\Models\Product;
use App\Models\Purchase;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePurchaseRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', Purchase::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'uuid', Rule::exists('stores', 'id')->withoutTrashed()->where('active', true)],
            'supplier_id' => ['nullable', 'uuid', Rule::exists('suppliers', 'id')->withoutTrashed()],
            'supplier_invoice' => ['nullable', 'string', 'max:50'],
            'purchased_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => [
                'required',
                'uuid',
                'distinct',
                Rule::exists('products', 'id')->withoutTrashed()->where('active', true),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999', 'decimal:0,3'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_id' => __('purchases.store'),
            'supplier_id' => __('purchases.supplier'),
            'supplier_invoice' => __('purchases.invoice'),
            'purchased_at' => __('purchases.date'),
            'notes' => __('purchases.notes'),
            'items' => __('purchases.items'),
            'items.*.product_id' => __('purchases.product'),
            'items.*.quantity' => __('purchases.quantity'),
            'items.*.unit_cost' => __('purchases.unit_cost'),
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

            if ($this->purchasedAt()->greaterThan(now()->addMinute())) {
                $validator->errors()->add('purchased_at', __('purchases.date_in_future'));
            }

            if (! $this->user()->canAccessStore((string) $this->input('store_id'))) {
                $validator->errors()->add('store_id', __('common.store_not_allowed'));
            }

            $units = Product::query()->stockable()->whereIn('id', array_column($this->input('items'), 'product_id'))
                ->pluck('unit', 'id');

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

    /** UTC moment; a value without offset is read in the display timezone. */
    public function purchasedAt(): CarbonInterface
    {
        return Carbon::parse((string) $this->input('purchased_at'), (string) config('app.display_timezone'))->utc();
    }

    /**
     * Items in the service format: quantity in thousandths, cost in cents.
     *
     * @return array<int, array{product_id: string, quantity: int, unit_cost_cents: int}>
     */
    public function items(): array
    {
        return array_map(fn (array $item): array => [
            'product_id' => (string) $item['product_id'],
            'quantity' => Money::toThousandths($item['quantity']),
            'unit_cost_cents' => Money::toCents($item['unit_cost']),
        ], array_values($this->validated('items')));
    }
}
