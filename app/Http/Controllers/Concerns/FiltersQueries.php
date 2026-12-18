<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Dates;
use App\Support\Like;
use Illuminate\Support\Carbon;

/** Helpers for list filters read from the query string. */
trait FiltersQueries
{
    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return Like::contains($value);
    }

    private function optional(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function parseDate(mixed $value, string $timezone): ?Carbon
    {
        return Dates::parseDay($value, $timezone);
    }
}
