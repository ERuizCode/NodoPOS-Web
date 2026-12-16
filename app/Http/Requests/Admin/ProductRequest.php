<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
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
                'nullable',
                'string',
                'max:50',
                Rule::unique('products', 'barcode')->withoutTrashed()->ignore($product),
            ],
            'sku' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('products', 'sku')->withoutTrashed()->ignore($product),
            ],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', Rule::in(Product::UNITS)],
            'price' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'tax_rate' => ['required', 'decimal:0,2', 'min:0', 'max:100'],
            'active' => ['required', 'boolean'],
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
     * Validated product attributes with money in cents and tax in basis points.
     *
     * @return array<string, mixed>
     */
    public function productAttributes(): array
    {
        $attributes = $this->validated();
        $price = $attributes['price'];
        $taxRate = $attributes['tax_rate'];
        unset($attributes['price'], $attributes['tax_rate'], $attributes['store_prices']);

        $attributes['price_cents'] = (int) round((float) $price * 100);
        $attributes['tax_rate'] = (int) round((float) $taxRate * 100);

        return $attributes;
    }
}
