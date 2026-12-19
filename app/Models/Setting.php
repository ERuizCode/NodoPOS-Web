<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * @property string $id
 * @property string $key
 * @property string|null $value
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use HasUuids;

    /** Known keys and their value when never saved; default_tax_rate is in basis points (1600 = 16 %); appearance is the business default look as JSON; logo_type is nodopos|initials|icon|image; out_of_stock is warn|block (what the POS does with a product short of stock); receipt_print is ask|always|never (printing after a sale). */
    public const DEFAULTS = [
        'business_name' => null,
        'receipt_header' => null,
        'receipt_footer' => null,
        'default_tax_rate' => '1600',
        'default_locale' => 'es',
        'appearance' => null,
        'logo_type' => 'nodopos',
        'logo_path' => null,
        'out_of_stock' => 'warn',
        'receipt_print' => 'ask',
    ];

    /**
     * @return array<string, string|null>
     */
    public static function values(): array
    {
        return array_merge(
            self::DEFAULTS,
            self::query()->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all(),
        );
    }

    /** Default tax rate as a percent string for forms, e.g. "16.00". */
    public static function defaultTaxPercent(): string
    {
        return number_format((int) self::values()['default_tax_rate'] / 100, 2, '.', '');
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function store(array $values): void
    {
        DB::transaction(function () use ($values) {
            foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
                self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });
    }
}
