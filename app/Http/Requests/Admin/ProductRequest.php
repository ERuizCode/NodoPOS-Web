<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Models\ProductKitItem;
use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    /**
     * Authorize before validating so an unauthorized user never sees validation errors.
     */
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product
            ? $this->user()->can('update', $product)
            : $this->user()->can('create', Product::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'category_id' => ['nullable', 'uuid', Rule::exists('categories', 'id')->withoutTrashed()],
            // One level only: the parent cannot be a variant itself.
            'parent_id' => [
                'nullable',
                'uuid',
                Rule::exists('products', 'id')->withoutTrashed()->whereNull('parent_id'),
                Rule::notIn($product instanceof Product ? [$product->id] : []),
            ],
            'barcode' => [
                ...self::sharedRules()['barcode'],
                Rule::unique('products', 'barcode')->withoutTrashed()->ignore($product),
            ],
            'sku' => [
                ...self::sharedRules()['sku'],
                Rule::unique('products', 'sku')->withoutTrashed()->ignore($product),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['nullable', 'boolean'],
            ...Arr::except(self::sharedRules(), ['barcode', 'sku']),
            // The form always sends price_tiers_sent, so removing every tier still clears them.
            'price_tiers_sent' => ['nullable', 'boolean'],
            'price_tiers' => ['sometimes', 'array', 'max:20'],
            'price_tiers.*.min_quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'price_tiers.*.price' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'kit_items_sent' => ['nullable', 'boolean'],
            'kit_items' => ['sometimes', 'array', 'max:50'],
            'kit_items.*.component_id' => ['required', 'uuid', Rule::exists('products', 'id')->withoutTrashed()],
            'kit_items.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'sat_product_code' => ['nullable', 'regex:/^\d{8}$/'],
            'sat_unit_code' => ['nullable', 'regex:/^[A-Z0-9]{2,3}$/'],
            'ieps_rate' => ['nullable', 'decimal:0,2', 'min:0', 'max:300'],
            'store_prices' => ['sometimes', 'array'],
            'store_prices.*.store_id' => [
                'required',
                'uuid',
                Rule::exists('stores', 'id')->withoutTrashed(),
            ],
            'store_prices.*.price' => ['nullable', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'store_prices.*.min_stock' => ['required', 'decimal:0,3', 'min:0', 'max:999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'price_tiers.*.min_quantity' => __('products.wholesale_min_quantity'),
            'price_tiers.*.price' => __('products.wholesale_price'),
            'parent_id' => __('products.variant_of'),
            'kit_items.*.component_id' => __('products.component'),
            'kit_items.*.quantity' => __('products.component_quantity'),
            'sat_product_code' => __('cfdi.sat_product_code'),
            'sat_unit_code' => __('cfdi.sat_unit_code'),
            'ieps_rate' => __('cfdi.ieps_rate'),
        ];
    }

    /**
     * Product field rules shared with the Excel import (uniqueness is added by each caller).
     *
     * @return array<string, array<mixed>>
     */
    public static function sharedRules(): array
    {
        return [
            'barcode' => ['nullable', 'string', 'max:50'],
            'sku' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', Rule::in(Product::UNITS)],
            'price' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'tax_rate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'active' => ['required', 'boolean'],
        ];
    }

    /**
     * Validated product attributes with money in cents and tax in basis points.
     *
     * @return array<string, mixed>
     */
    public function productAttributes(): array
    {
        return self::toAttributes(Arr::except($this->validated(), ['image', 'remove_image', 'price_tiers', 'price_tiers_sent', 'kit_items', 'kit_items_sent']));
    }

    /**
     * Wholesale tiers in thousandths and cents, or null when the request does not manage them.
     *
     * @return array<int, array{min_quantity: int, price_cents: int}>|null
     */
    public function priceTiers(): ?array
    {
        if (! $this->boolean('price_tiers_sent')) {
            return null;
        }

        return array_map(fn (array $tier) => [
            'min_quantity' => Money::toThousandths($tier['min_quantity']),
            'price_cents' => Money::toCents($tier['price']),
        ], array_values($this->validated('price_tiers') ?? []));
    }

    /**
     * Kit components in thousandths, or null when the request does not manage them.
     *
     * @return array<int, array{component_id: string, quantity: int}>|null
     */
    public function kitItems(): ?array
    {
        if (! $this->boolean('kit_items_sent')) {
            return null;
        }

        return array_map(fn (array $item) => [
            'component_id' => $item['component_id'],
            'quantity' => Money::toThousandths($item['quantity']),
        ], array_values($this->validated('kit_items') ?? []));
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $product = $this->route('product');

            // Without the permission store prices are ignored, so only check them for those who may set them.
            $storePrices = $this->user()->can('editStorePrices', Product::class) ? (array) $this->input('store_prices', []) : [];

            foreach ($storePrices as $index => $row) {
                if (is_array($row) && is_string($row['store_id'] ?? null) && ! $this->user()->canAccessStore($row['store_id'])) {
                    $validator->errors()->add("store_prices.$index.store_id", __('common.store_not_allowed'));
                }
            }

            if ($product instanceof Product && $this->filled('parent_id') && $product->variants()->exists()) {
                $validator->errors()->add('parent_id', __('products.has_variants'));
            }

            $components = is_array($this->input('kit_items')) ? array_column($this->input('kit_items'), 'component_id') : [];

            if ($components !== [] && $validator->errors()->isEmpty()) {
                // One level only: a kit's components are plain stock items, and a kit is not one of them.
                $invalid = count($components) !== count(array_unique($components))
                    || ($product instanceof Product && in_array($product->id, $components, true))
                    || Product::query()->whereIn('id', $components)->where(fn ($query) => $query->has('kitItems')->orHas('variants'))->exists();

                if ($invalid) {
                    $validator->errors()->add('kit_items', __('products.invalid_components'));
                } elseif ($product instanceof Product && ($product->variants()->exists() || ProductKitItem::query()->where('component_id', $product->id)->exists())) {
                    $validator->errors()->add('kit_items', __('products.cannot_be_kit'));
                }
            }

            if ($validator->errors()->isNotEmpty() || ! is_array($this->input('price_tiers'))) {
                return;
            }

            $quantities = array_column($this->priceTiers() ?? [], 'min_quantity');

            if (count($quantities) !== count(array_unique($quantities))) {
                $validator->errors()->add('price_tiers', __('products.tier_duplicate'));
            }
        }];
    }

    /**
     * @param  array<string, mixed>  $attributes  Validated data with price/tax_rate in pesos/percent.
     * @return array<string, mixed>
     */
    public static function toAttributes(array $attributes): array
    {
        $price = $attributes['price'];
        $taxRate = $attributes['tax_rate'];
        unset($attributes['price'], $attributes['tax_rate'], $attributes['store_prices']);

        $attributes['price_cents'] = Money::toCents($price);

        $attributes['tax_rate'] = (int) round((float) $taxRate * 100);

        if (array_key_exists('ieps_rate', $attributes)) {
            $attributes['ieps_rate'] = (int) round((float) $attributes['ieps_rate'] * 100);
        }

        return $attributes;
    }
}
