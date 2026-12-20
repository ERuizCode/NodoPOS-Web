<?php

namespace App\Exports;

use App\Models\Product;
use App\Support\Money;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class ProductsExport extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithHeadings
{
    /** Fixed English keys so the file can be imported back in any UI language. */
    public const COLUMNS = ['barcode', 'sku', 'name', 'category', 'unit', 'price', 'tax_rate', 'active'];

    /** Text columns (A-D) are written as strings so a name like =1+1 never becomes a formula. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['A', 'B', 'C', 'D'], true) && is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return self::COLUMNS;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        // shortcut: loads every product in memory, switch to FromQuery with chunks for very large catalogs
        return Product::query()
            ->with(['category' => fn ($query) => $query->withTrashed()])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => [
                $product->barcode,
                $product->sku,
                $product->name,
                $product->category?->name,
                $product->unit,
                Money::decimal($product->price_cents),
                $product->tax_rate / 100,
                $product->active ? 1 : 0,
            ])
            ->all();
    }
}
