<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;

/** Base for API requests: validation errors are keys (field → ["sync.validation.<rule>"]), never texts. */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        $errors = [];
        foreach ($validator->failed() as $field => $rules) {
            $errors[$field] = array_map(fn ($rule) => 'sync.validation.'.Str::snake((string) $rule), array_keys($rules));
        }

        throw new HttpResponseException(response()->json(['errors' => $errors], 422));
    }
}
