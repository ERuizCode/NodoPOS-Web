<?php

namespace App\Support;

class Money
{
    /** Converts decimal money to cents, e.g. "12.50" -> 1250. */
    public static function toCents(mixed $value): int
    {
        return (int) round((float) $value * 100);
    }

    /** Converts decimal quantities to thousandths, e.g. "1.5" -> 1500. */
    public static function toThousandths(mixed $value): int
    {
        return (int) round((float) $value * 1000);
    }

    /** Formats cents as MXN, e.g. 123456 -> $1,234.56. */
    public static function format(int $cents): string
    {
        $abs = number_format(abs($cents) / 100, 2);

        return ($cents < 0 ? '-' : '').'$'.$abs;
    }
}
