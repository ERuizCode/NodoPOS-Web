<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class Dates
{
    /** Parses a Y-m-d day; overflowing dates such as 2026-02-30 are rejected. */
    public static function parseDay(mixed $value, string $timezone): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $value, $timezone);

            return $parsed && $parsed->format('Y-m-d') === $value ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
