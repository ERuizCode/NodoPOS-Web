<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Carbon;

/** Helpers for list filters read from the query string. */
trait FiltersQueries
{
    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }

    private function optional(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function parseDate(mixed $value, string $timezone): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value, $timezone) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
