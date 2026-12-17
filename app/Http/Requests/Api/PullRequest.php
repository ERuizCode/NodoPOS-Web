<?php

namespace App\Http\Requests\Api;

class PullRequest extends ApiRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'since' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function since(): int
    {
        return (int) $this->integer('since', 0);
    }

    public function limit(): int
    {
        return (int) $this->integer('limit', 500);
    }
}
