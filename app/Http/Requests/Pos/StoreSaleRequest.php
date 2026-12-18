<?php

namespace App\Http\Requests\Pos;

use App\Models\Product;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\DiscountAuthorizationService;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSaleRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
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
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => [
                'required',
                'uuid',
                Rule::exists('products', 'id')->withoutTrashed()->where('active', true),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999', 'decimal:0,3'],
            'items.*.discount_type' => ['nullable', 'in:percent,amount'],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'discount_type' => ['nullable', 'in:percent,amount'],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999'],
            'customer_id' => ['nullable', 'uuid', Rule::exists('customers', 'id')->withoutTrashed()],
            // A free sale (total 0) has no payments; the service checks they match the total.
            'payments' => ['nullable', 'array', 'max:3'],
            'payments.*.method' => ['required', Rule::in(SalePayment::METHODS)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999'],
            'payments.*.tendered' => ['nullable', 'numeric', 'decimal:0,2', 'max:9999999'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items' => __('pos.cart'),
            'items.*.product_id' => __('pos.product'),
            'items.*.quantity' => __('pos.quantity'),
            'items.*.discount_type' => __('pos.discount'),
            'items.*.discount_value' => __('pos.discount'),
            'discount_type' => __('pos.sale_discount'),
            'discount_value' => __('pos.sale_discount'),
            'customer_id' => __('pos.customer'),
            'payments' => __('pos.payments'),
            'payments.*.method' => __('pos.method'),
            'payments.*.amount' => __('pos.amount'),
            'payments.*.tendered' => __('pos.tendered'),
            'payments.*.reference' => __('pos.reference'),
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

            $canDiscount = $this->user()->can('apply discounts') || $this->discountAuthorizer() !== null;
            $saleDiscount = (float) ($this->input('discount_value') ?? 0);

            if ($saleDiscount > 0 && ! $canDiscount) {
                $validator->errors()->add('discount_value', __('pos.discount_not_allowed'));
            }

            if ($this->input('discount_type') === 'percent' && $saleDiscount > 100) {
                $validator->errors()->add('discount_value', __('pos.discount_too_large'));
            }
            $units = Product::query()
                ->whereIn('id', array_column($this->input('items'), 'product_id'))
                ->pluck('unit', 'id');

            foreach ($this->input('items') as $index => $item) {
                if (! $canDiscount && (float) ($item['discount_value'] ?? 0) > 0) {
                    $validator->errors()->add("items.$index.discount_value", __('pos.discount_not_allowed'));
                }

                if (($item['discount_type'] ?? null) === 'percent' && (float) ($item['discount_value'] ?? 0) > 100) {
                    $validator->errors()->add("items.$index.discount_value", __('pos.discount_too_large'));
                }

                $quantity = (float) $item['quantity'];

                if (Product::requiresWholeQuantity($units->get($item['product_id']), $quantity)) {
                    $validator->errors()->add("items.$index.quantity", __('pos.whole_quantity'));
                }
            }
        }];
    }

    /** The supervisor whose PIN allows this cashier's next discount, when the cashier cannot give one alone. */
    public function discountAuthorizer(): ?User
    {
        $user = $this->user();
        $storeId = RegisterOpening::query()->openFor($user)->value('store_id');

        return is_string($storeId) && ! $user->can('apply discounts')
            ? app(DiscountAuthorizationService::class)->current($this->session(), $user, $storeId)
            : null;
    }

    /**
     * Items in the service format: quantity in thousandths, discount in basis points or cents.
     *
     * @return array<int, array{product_id: string, quantity: int, discount_type: string|null, discount_value: int}>
     */
    public function items(): array
    {
        return array_map(function (array $item): array {
            $value = Money::toCents($item['discount_value'] ?? 0);
            $type = $value > 0 ? ($item['discount_type'] ?? null) : null;

            return [
                'product_id' => (string) $item['product_id'],
                'quantity' => Money::toThousandths($item['quantity']),
                'discount_type' => $type,
                'discount_value' => $type === null ? 0 : $value,
            ];
        }, array_values($this->validated('items')));
    }

    /**
     * Sale-level discount in the service format (basis points or cents), or null.
     *
     * @return array{type: string, value: int}|null
     */
    public function saleDiscount(): ?array
    {
        $value = Money::toCents($this->validated('discount_value') ?? 0);
        $type = $this->validated('discount_type');

        return $value > 0 && is_string($type) ? ['type' => $type, 'value' => $value] : null;
    }

    /**
     * @return array<int, array{method: string, amount: int, tendered: int|null, reference: string|null}>
     */
    public function payments(): array
    {
        return array_map(fn (array $payment): array => [
            'method' => (string) $payment['method'],
            'amount' => Money::toCents($payment['amount']),
            'tendered' => isset($payment['tendered']) ? Money::toCents($payment['tendered']) : null,
            'reference' => isset($payment['reference']) && $payment['reference'] !== '' ? (string) $payment['reference'] : null,
        ], array_values($this->validated('payments') ?? []));
    }
}
