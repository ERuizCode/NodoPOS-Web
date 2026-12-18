<?php

namespace App\Support;

class Like
{
    /** Contains-pattern with %, _ and the escape character matched literally. */
    public static function contains(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }
}
