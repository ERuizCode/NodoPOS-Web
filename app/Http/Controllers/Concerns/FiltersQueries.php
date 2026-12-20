<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Dates;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Helpers for list filters read from the query string. */
trait FiltersQueries
{
    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return Like::contains($value);
    }

    /**
     * Matches $search (contains, case as the DB collates) in any of $columns.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|\Illuminate\Database\Query\Builder  $query
     * @param  array<int, string>  $columns
     */
    private function whereSearch($query, string $search, array $columns): void
    {
        $pattern = $this->like($search);
        $query->where(function ($group) use ($columns, $pattern) {
            foreach ($columns as $column) {
                $group->orWhereRaw("{$column} like ? escape '!'", [$pattern]);
            }
        });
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
