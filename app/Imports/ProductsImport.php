<?php

namespace App\Imports;

use App\Exports\ProductsExport;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Facades\Excel;

class ProductsImport implements ToArray
{
    public const MAX_ROWS = 5000;

    public const MAX_ERRORS = 50;

    private const REQUIRED_COLUMNS = ['name', 'unit', 'price', 'tax_rate'];

    private const BOOLEANS = [
        '1' => true, 'true' => true, 'yes' => true, 'si' => true, 'sí' => true,
        '0' => false, 'false' => false, 'no' => false,
    ];

    /** @var array<int, array<int, mixed>>|null */
    private ?array $rows = null;

    /**
     * Only the first sheet is read.
     *
     * @param  array<int, array<int, mixed>>  $array
     */
    public function array(array $array): void
    {
        $this->rows ??= $array;
    }

    /**
     * All-or-nothing import: any row error aborts before anything is saved.
     *
     * @return array{created: int, updated: int}
     *
     * @throws ValidationException
     */
    public function import(UploadedFile $file, ProductService $products): array
    {
        Excel::import($this, $file);

        $rows = $this->rows ?? [];
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), array_shift($rows) ?? []);

        $missing = array_diff(self::REQUIRED_COLUMNS, $header);
        if ($missing !== []) {
            $this->fail([__('products.import_missing_columns', ['columns' => implode(', ', $missing)])]);
        }

        // Keep the spreadsheet row number (header is row 1) and skip blank rows.
        $data = [];
        foreach ($rows as $index => $row) {
            $values = [];
            foreach ($header as $column => $key) {
                $values[$key] = $this->normalize($row[$column] ?? null);
            }
            if (array_filter($values, fn ($value) => $value !== null) !== []) {
                $data[$index + 2] = $values;
            }
        }

        if (count($data) > self::MAX_ROWS) {
            $this->fail([__('products.import_too_many_rows', ['max' => self::MAX_ROWS])]);
        }

        [$plan, $errors] = $this->validateRows($data);

        if ($errors !== []) {
            $this->fail(array_slice($errors, 0, self::MAX_ERRORS));
        }

        return DB::transaction(function () use ($plan, $products) {
            $categories = Category::query()->get()->keyBy(fn (Category $category) => mb_strtolower($category->name));
            $created = $updated = 0;

            foreach ($plan as $item) {
                $name = $item['category'];
                if ($name !== null) {
                    $categories[mb_strtolower($name)] ??= Category::create(['name' => $name]);
                    $item['attributes']['category_id'] = $categories[mb_strtolower($name)]->id;
                } else {
                    $item['attributes']['category_id'] = null;
                }

                $product = $item['product'] ?? new Product;
                $item['product'] === null ? $created++ : $updated++;
                $products->save($product, $item['attributes'], null);
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /**
     * @param  array<int, array<string, string|null>>  $data  Keyed by spreadsheet row number.
     * @return array{0: array<int, array{product: Product|null, category: string|null, attributes: array<string, mixed>}>, 1: array<int, string>}
     */
    private function validateRows(array $data): array
    {
        $plan = [];
        $errors = [];
        $seen = ['barcode' => [], 'sku' => []];
        $matched = [];

        foreach ($data as $number => $row) {
            $row = array_intersect_key($row, array_flip(ProductsExport::COLUMNS)) + array_fill_keys(ProductsExport::COLUMNS, null);
            $messages = [];

            $product = ($row['barcode'] !== null ? Product::query()->where('barcode', $row['barcode'])->first() : null)
                ?? ($row['sku'] !== null ? Product::query()->where('sku', $row['sku'])->first() : null);

            foreach (['barcode', 'sku'] as $field) {
                $key = $row[$field] === null ? null : mb_strtolower(trim($row[$field]));
                if ($key !== null && isset($seen[$field][$key])) {
                    $messages[] = __('validation.unique', ['attribute' => $field]);
                }
                if ($key !== null) {
                    $seen[$field][$key] = true;
                }
            }

            // Two rows resolving to the same existing product (e.g. one by barcode, one by SKU).
            if ($product !== null && isset($matched[$product->id]) && $messages === []) {
                $messages[] = __('validation.unique', ['attribute' => 'sku']);
            }
            if ($product !== null) {
                $matched[$product->id] = true;
            }

            $row['active'] = $row['active'] === null ? true : (self::BOOLEANS[mb_strtolower($row['active'])] ?? $row['active']);

            $rules = ProductRequest::sharedRules();
            foreach (['barcode', 'sku'] as $field) {
                $rules[$field][] = Rule::unique('products', $field)->withoutTrashed()->ignore($product);
            }
            $rules['category'] = ['nullable', 'string', 'max:255'];

            $validator = Validator::make($row, $rules);
            $messages = [...$messages, ...$validator->errors()->all()];

            if ($messages !== []) {
                foreach ($messages as $message) {
                    $errors[] = __('products.import_row_error', ['row' => $number, 'message' => $message]);
                }

                continue;
            }

            $plan[] = [
                'product' => $product,
                'category' => $row['category'],
                'attributes' => ProductRequest::toAttributes(Arr::except($validator->validated(), ['category'])),
            ];
        }

        return [$plan, $errors];
    }

    /** Cells arrive as strings, numbers or booleans: trim and turn them into string|null. */
    private function normalize(mixed $value): ?string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) && floor($value) === $value) {
            return sprintf('%.0f', $value);
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * Errors are keyed file.N because Inertia only exposes the first message of each key.
     *
     * @param  array<int, string>  $messages
     *
     * @throws ValidationException
     */
    private function fail(array $messages): never
    {
        throw ValidationException::withMessages(
            collect($messages)->mapWithKeys(fn ($message, $i) => ["file.$i" => $message])->all(),
        );
    }
}
