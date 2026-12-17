<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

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
            'wholesale_price' => ['nullable', 'required_with:wholesale_min_quantity', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'wholesale_min_quantity' => ['nullable', 'required_with:wholesale_price', 'decimal:0,3', 'gt:0', 'max:999999'],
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
            'wholesale_price' => __('products.wholesale_price'),
            'wholesale_min_quantity' => __('products.wholesale_min_quantity'),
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
        return self::toAttributes(Arr::except($this->validated(), ['image', 'remove_image']));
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

        // Only the product form sends wholesale fields; the Excel import leaves them as they are.
        if (array_key_exists('wholesale_price', $attributes)) {
            $wholesale = $attributes['wholesale_price'];
            $attributes['wholesale_price_cents'] = $wholesale === null ? null : Money::toCents($wholesale);
            $attributes['wholesale_min_quantity'] = $wholesale === null ? null : Money::toThousandths($attributes['wholesale_min_quantity']);
            unset($attributes['wholesale_price']);
        }
        $attributes['tax_rate'] = (int) round((float) $taxRate * 100);

        if (array_key_exists('ieps_rate', $attributes)) {
            $attributes['ieps_rate'] = (int) round((float) $attributes['ieps_rate'] * 100);
        }

        return $attributes;
    }
}
