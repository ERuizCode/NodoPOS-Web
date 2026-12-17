<?php

namespace App\Support;

class Money
{
    /** Formats cents as MXN, e.g. 123456 -> $1,234.56. */
    public static function format(int $cents): string
    {
        $abs = number_format(abs($cents) / 100, 2);

        return ($cents < 0 ? '-' : '').'$'.$abs;
    }
}
