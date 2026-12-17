<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Sync API error: carries a translation key (never a text) and an HTTP status. */
class SyncException extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly int $status = 422)
    {
        parent::__construct($key);
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => $this->key], $this->status);
    }
}
